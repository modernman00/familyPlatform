<?php

declare(strict_types=1);

namespace App\services;

use GdImage;
use RuntimeException;

/**
 * FamilyHistorianCardRenderer
 *
 * Server-side 2x supersampled GD + FreeType graphic card synthesiser for the
 * "Do You Know?" Automated Timeline Posts Engine (£0 SaaS cost).
 *
 * Outputs crisp 1200x750 progressive JPEGs into resources/images/post/ and returns
 * the bare filename for post.post_img0.
 */
final class FamilyHistorianCardRenderer
{
    public const WIDTH = 1200;
    public const HEIGHT = 960;
    public const SPOTLIGHT_HEIGHT = 1200;
    public const COMPACT_HEIGHT = 680;
    private const SS = 2;

    /**
     * Render a "Do You Know?" card and save it to resources/images/post/<filename>.
     *
     * @param string $pillar One of: monthly_birthdays, occupation_skills, family_tree_roots, union_milestones, activity_milestone
     * @param array<string, mixed> $data
     * @param string $famCode
     * @param string $periodKey
     * @return string|null Bare filename for post.post_img0
     */
    public static function renderAndSave(string $pillar, array $data, string $famCode, string $periodKey): ?string
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext')) {
            error_log('[FamilyHistorianCardRenderer] GD or FreeType extension unavailable.');
            return null;
        }

        try {
            $root = dirname(__DIR__, 2);
            $outDir = $root . '/resources/images/post';
            if (!is_dir($outDir) && !@mkdir($outDir, 0755, true) && !is_dir($outDir)) {
                return null;
            }

            $hash = substr(hash('sha256', $famCode . '|' . $pillar . '|' . $periodKey), 0, 12);
            $safePillar = preg_replace('/[^a-z0-9_]/i', '', $pillar) ?? 'digest';
            $filename = 'historian_' . $safePillar . '_' . $hash . '.jpg';

            return self::renderToFilename($pillar, $data, $famCode, $filename) ? $filename : null;
        } catch (\Throwable $e) {
            error_log('[FamilyHistorianCardRenderer] Render error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Render a card directly into an existing or target bare filename under resources/images/post/.
     *
     * @param array<string, mixed> $data
     */
    public static function renderToFilename(string $pillar, array $data, string $famCode, string $filename): bool
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext')) {
            return false;
        }
        $cleanName = basename(trim($filename));
        if ($cleanName === '' || !str_ends_with(strtolower($cleanName), '.jpg')) {
            return false;
        }

        try {
            $root = dirname(__DIR__, 2);
            $outDir = $root . '/resources/images/post';
            if (!is_dir($outDir) && !@mkdir($outDir, 0755, true) && !is_dir($outDir)) {
                return false;
            }
            $fullPath = $outDir . '/' . $cleanName;

            $canvas = self::compose($pillar, $data, $famCode, $root);
            imageinterlace($canvas, true);
            ob_start();
            imagejpeg($canvas, null, 92);
            $jpeg = (string)ob_get_clean();
            imagedestroy($canvas);

            return $jpeg !== '' && @file_put_contents($fullPath, $jpeg) !== false;
        } catch (\Throwable $e) {
            error_log('[FamilyHistorianCardRenderer::renderToFilename] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Compute the optimal output height (1x) for the given pillar and dataset
     * so cards never suffer from hollow bottom dead space.
     *
     * @param array<string, mixed> $data
     * @return int<540, 1200>
     */
    private static function resolveOutputHeight(string $pillar, array $data): int
    {
        $resolved = match ($pillar) {
            'milestone_spotlight', 'birthday_group_card', 'birthday_goodwill_video' => self::SPOTLIGHT_HEIGHT,
            'monthly_birthdays' => (function () use ($data): int {
                $members = is_array($data['members'] ?? null) ? array_slice($data['members'], 0, 6) : [];
                $rows = max(1, (int)ceil(max(1, count($members)) / 2));
                // 1 row -> 580px, 2 rows -> 760px, 3 rows -> 940px
                return match ($rows) {
                    1 => 580,
                    2 => 760,
                    default => 940,
                };
            })(),
            'occupation_skills' => (function () use ($data): int {
                $items = is_array($data['items'] ?? null) ? array_slice($data['items'], 0, 5) : [];
                $cnt = max(1, count($items));
                return min(self::HEIGHT, max(540, 330 + $cnt * 120));
            })(),
            'union_milestones' => (function () use ($data): int {
                $unions = is_array($data['unions'] ?? null) ? array_slice($data['unions'], 0, 4) : [];
                $cnt = max(1, count($unions));
                return min(self::HEIGHT, max(560, 320 + $cnt * 155));
            })(),
            'family_tree_roots' => 760,
            'activity_milestone', 'activity' => 720,
            default => self::SPOTLIGHT_HEIGHT,
        };

        return max(540, min(1200, $resolved));
    }

    /**
     * Compose the 2x supersampled canvas and downsample to crisp 1x output.
     *
     * @param array<string, mixed> $data
     */
    private static function compose(string $pillar, array $data, string $famCode, string $root): GdImage
    {
        $outW = self::WIDTH;
        $outH = self::resolveOutputHeight($pillar, $data);
        $w = $outW * self::SS;
        $h = $outH * self::SS;
        $img = imagecreatetruecolor($w, $h);
        if ($img === false) {
            throw new RuntimeException('Failed to allocate GD canvas');
        }
        imagealphablending($img, true);
        imagesavealpha($img, true);

        $palette = self::paletteForPillar($pillar);
        if ($pillar === 'milestone_spotlight' && self::isBirthdayData($data)) {
            self::drawBirthdayPartyBody($img, $w, $h, $data, $root, $famCode);
        } elseif ($pillar === 'birthday_group_card') {
            self::drawGroupCardRevealBody($img, $w, $h, $data, $root, $famCode);
        } elseif ($pillar === 'birthday_goodwill_video') {
            self::drawGoodwillVideoRevealBody($img, $w, $h, $data, $root, $famCode);
        } elseif ($pillar === 'milestone_spotlight') {
            self::drawMilestoneSpotlightBody($img, $w, $h, $data, $palette, $root, $famCode);
        } else {
            self::drawGradientBackground($img, $w, $h, $palette['bg_top'], $palette['bg_bottom']);
            self::compositeSharedPosterBackdrop($img, $w, $h, $pillar, $root, $palette['bg_top']);
            self::drawAmbientGlow($img, $w, $h, $palette['accent']);

            // Subtle outer heritage frame
            self::drawRoundedRectOutline($img, 48, 48, $w - 48, $h - 48, 36, $palette['border'], 95, 3);

            // Header pill + Family Historian brand mark
            self::drawHeader($img, $w, $palette['pill_label'], $palette['accent'], $palette['accent_text'], $famCode);

            // Pillar-specific body
            match ($pillar) {
                'monthly_birthdays' => self::drawBirthdaysBody($img, $w, $h, $data, $palette, $root),
                'occupation_skills' => self::drawOccupationsBody($img, $w, $h, $data, $palette),
                'family_tree_roots' => self::drawFamilyTreeBody($img, $w, $h, $data, $palette),
                'union_milestones' => self::drawUnionsBody($img, $w, $h, $data, $palette),
                'activity_milestone', 'activity' => self::drawActivityBody($img, $w, $h, $data, $palette),
                default => self::drawFamilyTreeBody($img, $w, $h, $data, $palette),
            };

            // Footer watermark
            self::drawFooter($img, $w, $h, $famCode, $palette);
        }

        // Downsample 2x -> 1x for crisp anti-aliased edges and typography
        $out = imagecreatetruecolor($outW, $outH);
        if ($out === false) {
            imagedestroy($img);
            throw new RuntimeException('Failed to allocate output GD canvas');
        }
        imagecopyresampled($out, $img, 0, 0, 0, 0, $outW, $outH, $w, $h);
        imagedestroy($img);

        return $out;
    }

    /**
     * @return array{bg_top: array{0:int,1:int,2:int}, bg_bottom: array{0:int,1:int,2:int}, accent: array{0:int,1:int,2:int}, accent_text: array{0:int,1:int,2:int}, card_bg: array{0:int,1:int,2:int}, border: array{0:int,1:int,2:int}, pill_label: string}
     */
    private static function paletteForPillar(string $pillar): array
    {
        return match ($pillar) {
            'monthly_birthdays' => [
                'bg_top' => [30, 27, 75],       // Deep Indigo #1e1b4b
                'bg_bottom' => [49, 46, 129],   // Indigo #312e81
                'accent' => [245, 158, 11],     // Warm Gold #f59e0b
                'accent_text' => [15, 23, 42],  // Slate 900 on gold (high contrast)
                'card_bg' => [255, 255, 255],
                'border' => [252, 211, 77],
                'pill_label' => 'DO YOU KNOW?  •  BIRTHDAYS THIS MONTH',
            ],
            'occupation_skills' => [
                'bg_top' => [15, 23, 42],       // Slate 900 #0f172a
                'bg_bottom' => [30, 41, 59],    // Slate 800 #1e293b
                'accent' => [16, 185, 129],     // Emerald #10b981
                'accent_text' => [15, 23, 42],
                'card_bg' => [255, 255, 255],
                'border' => [110, 231, 183],
                'pill_label' => 'DO YOU KNOW?  •  OCCUPATIONS & SKILLS',
            ],
            'family_tree_roots' => [
                'bg_top' => [20, 44, 36],       // Deep Forest #142c24
                'bg_bottom' => [17, 58, 45],    // Forest #113a2d
                'accent' => [251, 191, 36],     // Amber #fbbf24
                'accent_text' => [15, 23, 42],
                'card_bg' => [255, 255, 255],
                'border' => [167, 243, 208],
                'pill_label' => 'DO YOU KNOW?  •  FAMILY TREE & ROOTS',
            ],
            'union_milestones' => [
                'bg_top' => [59, 17, 36],       // Deep Plum/Burgundy #3b1124
                'bg_bottom' => [88, 28, 56],    // Plum #581c38
                'accent' => [253, 224, 71],     // Champagne Gold #fde047
                'accent_text' => [15, 23, 42],
                'card_bg' => [255, 255, 255],
                'border' => [253, 186, 116],
                'pill_label' => 'DO YOU KNOW?  •  UNIONS & ANNIVERSARIES',
            ],
            'milestone_spotlight' => [
                'bg_top' => [30, 27, 75],       // Deep Imperial Indigo #1e1b4b
                'bg_bottom' => [15, 23, 42],    // Slate Obsidian #0f172a
                'accent' => [245, 158, 11],     // Warm Sovereign Gold #f59e0b
                'accent_text' => [15, 23, 42],
                'card_bg' => [255, 255, 255],
                'border' => [251, 191, 36],     // Gold Accent #fbbf24
                'pill_label' => 'FAMILY MILESTONE SPOTLIGHT',
            ],
            default => [
                'bg_top' => [23, 37, 84],       // Royal Navy #172554
                'bg_bottom' => [30, 58, 138],   // Blue 900 #1e3a8a
                'accent' => [56, 189, 248],     // Sky #38bdf8
                'accent_text' => [15, 23, 42],
                'card_bg' => [255, 255, 255],
                'border' => [147, 197, 253],
                'pill_label' => 'DO YOU KNOW?  •  MEMORY SPOTLIGHT',
            ],
        };
    }

    /**
     * @param array{0:int,1:int,2:int} $accent
     * @param array{0:int,1:int,2:int} $accentText
     */
    private static function drawHeader(GdImage $img, int $w, string $pillLabel, array $accent, array $accentText, string $famCode): void
    {
        $sansBold = self::font('sans_bold');
        $pillFontSize = 32;
        $bb = imagettfbbox($pillFontSize, 0, $sansBold, $pillLabel);
        $textW = $bb !== false ? abs($bb[2] - $bb[0]) : 620;
        $pillW = $textW + 84;
        $pillH = 76;
        $pillX = 110;
        $pillY = 96;

        self::drawFilledRoundedRect($img, $pillX, $pillY, $pillX + $pillW, $pillY + $pillH, 38, $accent, 0);
        imagettftext($img, $pillFontSize, 0, $pillX + 42, $pillY + 50, self::col($img, $accentText, 0), $sansBold, $pillLabel);

        // Family code badge on top right
        $cleanCode = '#' . ltrim(strtoupper(trim($famCode)), '#');
        $codeBb = imagettfbbox(32, 0, $sansBold, $cleanCode);
        $codeW = $codeBb !== false ? abs($codeBb[2] - $codeBb[0]) : 180;
        $rightX = $w - 110 - ($codeW + 64);
        self::drawFilledRoundedRect($img, $rightX, $pillY, $w - 110, $pillY + $pillH, 38, [255, 255, 255], 108);
        imagettftext($img, 32, 0, $rightX + 32, $pillY + 50, self::col($img, [255, 255, 255], 0), $sansBold, $cleanCode);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $palette
     */
    private static function drawBirthdaysBody(GdImage $img, int $w, int $h, array $data, array $palette, string $root): void
    {
        $serif = self::font('playfair');
        $sans = self::font('sans');
        /** @var array<int, array<string, mixed>> $members */
        $members = is_array($data['members'] ?? null) ? $data['members'] : [];
        $count = count($members);
        $monthName = (string)($data['month_name'] ?? date('F'));

        $headline = $count === 1
            ? "1 Birthday in {$monthName}"
            : "{$count} Birthdays in {$monthName}";
        imagettftext($img, 80, 0, 110, 300, self::col($img, [255, 255, 255], 0), $serif, $headline);

        $sub = 'Celebrating our wonderful family members this month';
        imagettftext($img, 38, 0, 110, 376, self::col($img, [226, 232, 240], 10), $sans, $sub);

        // Render up to 6 member cards in a 2-column x 3-row grid
        $shown = array_slice($members, 0, 6);
        $startX = 110;
        $startY = 445;
        $colW = 1040;
        $rowH = 330;
        $gapX = 100;
        $gapY = 42;

        $avatarColors = [
            [245, 158, 11],
            [16, 185, 129],
            [56, 189, 248],
            [244, 114, 182],
            [167, 139, 250],
            [251, 146, 60],
        ];

        foreach ($shown as $idx => $m) {
            $col = $idx % 2;
            $row = intdiv($idx, 2);
            $cx = $startX + $col * ($colW + $gapX);
            $cy = $startY + $row * ($rowH + $gapY);

            // Translucent glass card
            self::drawFilledRoundedRect($img, $cx, $cy, $cx + $colW, $cy + $rowH, 28, [255, 255, 255], 112);
            self::drawRoundedRectOutline($img, $cx, $cy, $cx + $colW, $cy + $rowH, 28, [255, 255, 255], 95, 2);

            $avatarCx = $cx + 115;
            $avatarCy = $cy + (int)($rowH / 2);
            $avatarR = 72;

            $name = self::truncateText((string)($m['full_name'] ?? 'Family Member'), $sans, 34, 680);
            $dayLabel = (string)($m['day_month_label'] ?? '');

            $drawnPhoto = self::drawCircularAvatar($img, (string)($m['avatar'] ?? ''), $avatarCx, $avatarCy, $avatarR, $root);
            if (!$drawnPhoto) {
                $bgCol = $avatarColors[$idx % count($avatarColors)];
                imagefilledellipse($img, $avatarCx, $avatarCy, $avatarR * 2, $avatarR * 2, self::col($img, $bgCol, 0));
                $initials = self::initials((string)($m['full_name'] ?? 'FM'));
                self::drawCenteredText($img, $initials, $sans, 42, $avatarCx, $avatarCy + 15, [15, 23, 42]);
            }

            imagettftext($img, 42, 0, $cx + 225, $cy + 145, self::col($img, [255, 255, 255], 0), $sans, $name);
            imagettftext($img, 34, 0, $cx + 225, $cy + 210, self::col($img, $palette['accent'], 0), $sans, $dayLabel);
        }

        if ($count > 6) {
            $more = '+' . ($count - 6) . ' more birthday' . (($count - 6) > 1 ? 's' : '') . ' this month';
            imagettftext($img, 32, 0, 110, $h - 175, self::col($img, $palette['accent'], 0), $sans, $more);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $palette
     */
    private static function drawOccupationsBody(GdImage $img, int $w, int $h, array $data, array $palette): void
    {
        $serif = self::font('playfair');
        $sans = self::font('sans');

        imagettftext($img, 78, 0, 110, 300, self::col($img, [255, 255, 255], 0), $serif, 'What Our Family Builds & Leads');

        $total = (int)($data['total_members'] ?? 0);
        $distinct = (int)($data['distinct_count'] ?? 0);
        $sub = "{$total} family members represented across {$distinct} professions & skills";
        imagettftext($img, 38, 0, 110, 376, self::col($img, [203, 213, 225], 5), $sans, $sub);

        /** @var array<int, array{label:string, count:int, pct:int}> $items */
        $items = array_slice(is_array($data['items'] ?? null) ? $data['items'] : [], 0, 5);
        $maxCount = 1;
        foreach ($items as $item) {
            if ((int)$item['count'] > $maxCount) {
                $maxCount = (int)$item['count'];
            }
        }

        $barColors = [
            [16, 185, 129],
            [56, 189, 248],
            [245, 158, 11],
            [167, 139, 250],
            [244, 114, 182],
        ];

        $y = 485;
        $trackX = 110;
        $trackW = $w - 220;
        foreach ($items as $idx => $item) {
            $label = self::truncateText((string)$item['label'], $sans, 38, 1400);
            $cnt = (int)$item['count'];
            $pct = (int)$item['pct'];
            $countLabel = $cnt . ' ' . ($cnt === 1 ? 'member' : 'members') . " ({$pct}%)";

            imagettftext($img, 38, 0, $trackX, $y, self::col($img, [255, 255, 255], 0), $sans, $label);
            $cBb = imagettfbbox(34, 0, $sans, $countLabel);
            $cW = $cBb !== false ? abs($cBb[2] - $cBb[0]) : 220;
            imagettftext($img, 34, 0, $trackX + $trackW - $cW, $y, self::col($img, [226, 232, 240], 5), $sans, $countLabel);

            $barY = $y + 30;
            $barH = 54;
            self::drawFilledRoundedRect($img, $trackX, $barY, $trackX + $trackW, $barY + $barH, 27, [255, 255, 255], 110);

            $fillW = max(60, (int)round(($cnt / $maxCount) * $trackW));
            self::drawFilledRoundedRect($img, $trackX, $barY, $trackX + $fillW, $barY + $barH, 27, $barColors[$idx % count($barColors)], 0);

            $y += 225;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $palette
     */
    private static function drawFamilyTreeBody(GdImage $img, int $w, int $h, array $data, array $palette): void
    {
        $serif = self::font('playfair');
        $sans = self::font('sans');

        imagettftext($img, 82, 0, 110, 300, self::col($img, [255, 255, 255], 0), $serif, 'Our Living Family Heritage');
        imagettftext($img, 38, 0, 110, 376, self::col($img, [209, 250, 229], 10), $sans, 'A snapshot of our growing family tree and global roots');

        $gens = (int)($data['generation_depth'] ?? 1);
        $branches = (int)($data['total_branches'] ?? 0);
        /** @var array<int, string> $countries */
        $countries = is_array($data['countries'] ?? null) ? $data['countries'] : [];
        $countryCount = count($countries);

        $cards = [
            ['value' => (string)$gens, 'label' => $gens === 1 ? 'Generation' : 'Generations'],
            ['value' => (string)$branches, 'label' => $branches === 1 ? 'Family Branch' : 'Family Branches'],
            ['value' => (string)max(1, $countryCount), 'label' => $countryCount === 1 ? 'Country' : 'Countries'],
        ];

        $cardW = 680;
        $cardH = 560;
        $gap = 70;
        $startX = 110;
        $cardY = 480;

        foreach ($cards as $i => $c) {
            $cx = $startX + $i * ($cardW + $gap);
            self::drawFilledRoundedRect($img, $cx, $cardY, $cx + $cardW, $cardY + $cardH, 36, [255, 255, 255], 112);
            self::drawRoundedRectOutline($img, $cx, $cardY, $cx + $cardW, $cardY + $cardH, 36, $palette['accent'], 50, 3);

            self::drawCenteredText($img, $c['value'], $serif, 156, $cx + (int)($cardW / 2), $cardY + 305, $palette['accent']);
            self::drawCenteredText($img, strtoupper($c['label']), $sans, 36, $cx + (int)($cardW / 2), $cardY + 440, [255, 255, 255]);
        }

        if ($countryCount > 0) {
            $list = 'Roots & Homes: ' . implode('  •  ', array_slice($countries, 0, 5));
            if ($countryCount > 5) {
                $list .= '  +' . ($countryCount - 5) . ' more';
            }
            $list = self::truncateText($list, $sans, 38, $w - 220);
            imagettftext($img, 38, 0, 110, $cardY + $cardH + 100, self::col($img, [226, 232, 240], 5), $sans, $list);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $palette
     */
    private static function drawUnionsBody(GdImage $img, int $w, int $h, array $data, array $palette): void
    {
        $serif = self::font('playfair');
        $sans = self::font('sans');

        imagettftext($img, 80, 0, 110, 300, self::col($img, [255, 255, 255], 0), $serif, 'Celebrating Enduring Unions');
        $totalUnions = (int)($data['total_unions'] ?? 0);
        $sub = "Honouring {$totalUnions} cherished " . ($totalUnions === 1 ? 'marriage & partnership' : 'marriages & partnerships') . ' in our family tree';
        imagettftext($img, 38, 0, 110, 376, self::col($img, [253, 230, 138], 5), $sans, $sub);

        /** @var array<int, array<string, mixed>> $unions */
        $unions = array_slice(is_array($data['unions'] ?? null) ? $data['unions'] : [], 0, 4);
        $y = 460;
        $cardW = $w - 220;
        $cardH = 240;

        foreach ($unions as $u) {
            self::drawFilledRoundedRect($img, 110, $y, 110 + $cardW, $y + $cardH, 30, [255, 255, 255], 112);
            self::drawRoundedRectOutline($img, 110, $y, 110 + $cardW, $y + $cardH, 30, $palette['accent'], 60, 2);

            $couple = self::truncateText((string)($u['couple_label'] ?? 'Family Couple'), $serif, 48, $cardW - 560);
            $milestone = (string)($u['milestone_label'] ?? 'Cherished Union');

            imagettftext($img, 48, 0, 160, $y + 138, self::col($img, [255, 255, 255], 0), $serif, $couple);

            $mBb = imagettfbbox(34, 0, $sans, $milestone);
            $mW = $mBb !== false ? abs($mBb[2] - $mBb[0]) : 280;
            $badgeX = 110 + $cardW - $mW - 96;
            self::drawFilledRoundedRect($img, $badgeX, $y + 78, 110 + $cardW - 45, $y + 162, 42, $palette['accent'], 0);
            imagettftext($img, 34, 0, $badgeX + 26, $y + 133, self::col($img, $palette['accent_text'], 0), $sans, $milestone);

            $y += $cardH + 42;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $palette
     */
    private static function drawActivityBody(GdImage $img, int $w, int $h, array $data, array $palette): void
    {
        $serif = self::font('playfair');
        $sans = self::font('sans');
        $sansBold = self::font('sans_bold');

        imagettftext($img, 82, 0, 110, 300, self::col($img, [255, 255, 255], 0), $serif, 'Most-Loved Family Moment');

        $peakDay = (string)($data['peak_day'] ?? 'Sunday');
        $totalPosts = (int)($data['total_posts'] ?? 0);
        $sub = "{$totalPosts} family stories shared recently  •  Peak day: {$peakDay}";
        imagettftext($img, 40, 0, 110, 376, self::col($img, [191, 219, 254], 5), $sans, $sub);

        // Spotlight quote card
        $cardX = 110;
        $cardY = 440;
        $cardW = $w - 220;
        $cardH = $h - 590;
        self::drawFilledRoundedRect($img, $cardX, $cardY, $cardX + $cardW, $cardY + $cardH, 40, [255, 255, 255], 112);
        self::drawRoundedRectOutline($img, $cardX, $cardY, $cardX + $cardW, $cardY + $cardH, 40, $palette['accent'], 50, 3);

        $author = self::stripEmojis((string)($data['top_author'] ?? 'Family Member'));
        $score = (int)($data['top_score'] ?? 0);
        $excerpt = self::sanitiseExcerpt((string)($data['top_excerpt'] ?? ''));

        // Wrap excerpt into max 4 lines at high-impact mobile-legible scale
        $lines = self::wrapText($excerpt, $serif, 64, $cardW - 160, 4);
        $lineCount = max(1, count($lines));
        $lineH = 98;
        $totalTextH = ($lineCount - 1) * $lineH + 64;
        $availH = $cardH - 180;
        $lineY = $cardY + max(130, intdiv(max(0, $availH - $totalTextH), 2) + 80);
        foreach ($lines as $line) {
            imagettftext($img, 64, 0, $cardX + 80, $lineY, self::col($img, [255, 255, 255], 0), $serif, $line);
            $lineY += $lineH;
        }

        // Author + love count
        $meta = "Shared by {$author}  •  {$score} " . ($score === 1 ? 'reaction' : 'reactions');
        imagettftext($img, 44, 0, $cardX + 80, $cardY + $cardH - 76, self::col($img, $palette['accent'], 0), $sansBold, $meta);
    }

    /**
     * Draw a high-prestige Royal Heritage Parchment & 24k Gold portrait card for an upcoming
     * personal birthday, anniversary, or family milestone.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $palette
     */
    private static function drawMilestoneSpotlightBody(
        GdImage $img,
        int $w,
        int $h,
        array $data,
        array $palette,
        string $root,
        string $famCode = ''
    ): void {
        $playfair = self::font('playfair');
        $cormorantItalic = self::font('cormorant_italic');
        $cinzel = self::font('cinzel');
        $sansBold = self::font('sans_bold');
        $sans = self::font('sans');

        $title = self::stripEmojis(trim((string)($data['title'] ?? 'Family Milestone')));
        $daysRemaining = (int)($data['days_remaining'] ?? 0);
        $targetDate = self::stripEmojis(trim((string)($data['target_date'] ?? '')));
        $avatarName = trim((string)($data['avatar'] ?? ''));
        $rawMsg = self::stripEmojis(trim((string)($data['meaningful_message'] ?? '')));
        $meaningfulMsg = ($rawMsg !== '' && preg_match('/[a-zA-Z0-9]/', $rawMsg) === 1)
            ? $rawMsg
            : 'Another wonderful year of joy, growth, and cherished family memories.';
        $cleanCode = '#' . ltrim(strtoupper(trim($famCode !== '' ? $famCode : 'FAMILY')), '#');

        // 1. Rich Royal Bordeaux Velvet Outer Mat (#4a0e1e -> #24060e)
        self::drawGradientBackground($img, $w, $h, [74, 14, 30], [36, 6, 14]);

        // Outer fine gold frame on velvet mat
        imagerectangle($img, 20, 20, $w - 20, $h - 20, self::col($img, [184, 146, 68], 40));

        // 2. Main Warm Heritage Ivory Stationery Card (#fdfaf3) with 24k Gold Bezel
        $cardX = 40;
        $cardY = 40;
        $cardW = $w - 80;
        $cardH = $h - 80;
        $cx = intdiv($w, 2);

        // Soft drop shadow on velvet mat
        self::drawFilledRoundedRect($img, $cardX + 10, $cardY + 14, $cardX + $cardW + 10, $cardY + $cardH + 14, 44, [14, 2, 6], 45);
        // 24k Champagne Gold outer bezel (6px)
        self::drawFilledRoundedRect($img, $cardX, $cardY, $cardX + $cardW, $cardY + $cardH, 42, [206, 166, 72], 0);
        // Warm Heritage Ivory Parchment surface (solid, 0 alpha -> razor-sharp contrast)
        self::drawFilledRoundedRect($img, $cardX + 8, $cardY + 8, $cardX + $cardW - 8, $cardY + $cardH - 8, 36, [253, 250, 243], 0);

        // Inner fine engraved double-rule border with corner diamonds
        $inX1 = $cardX + 28;
        $inY1 = $cardY + 28;
        $inX2 = $cardX + $cardW - 28;
        $inY2 = $cardY + $cardH - 28;
        imagerectangle($img, $inX1, $inY1, $inX2, $inY2, self::col($img, [212, 184, 128], 0));
        imagerectangle($img, $inX1 + 6, $inY1 + 6, $inX2 - 6, $inY2 - 6, self::col($img, [232, 217, 184], 0));

        $diamondCol = self::col($img, [184, 138, 44], 0);
        foreach ([[$inX1, $inY1], [$inX2, $inY1], [$inX1, $inY2], [$inX2, $inY2]] as [$dx, $dy]) {
            imagefilledpolygon($img, [$dx, $dy - 12, $dx + 12, $dy, $dx, $dy + 12, $dx - 12, $dy], $diamondCol);
        }

        // 3. Top Editorial Header Bar (46pt bold for mobile-first legibility)
        $headerY = $cardY + 56;
        $pillH = 104;
        $leftPillText = 'MILESTONE SPOTLIGHT';
        $bbLeft = imagettfbbox(46, 0, $sansBold, $leftPillText);
        $leftTextW = $bbLeft !== false ? (int)abs($bbLeft[2] - $bbLeft[0]) : 640;
        $leftPillW = $leftTextW + 96;
        $leftPillX = $cardX + 64;

        // Solid Royal Bordeaux pill with gold border and crisp white bold text (11.4:1 contrast)
        self::drawFilledRoundedRect($img, $leftPillX - 3, $headerY - 3, $leftPillX + $leftPillW + 3, $headerY + $pillH + 3, 54, [206, 166, 72], 0);
        self::drawFilledRoundedRect($img, $leftPillX, $headerY, $leftPillX + $leftPillW, $headerY + $pillH, 52, [107, 18, 38], 0);
        imagettftext($img, 46, 0, $leftPillX + 48, $headerY + 69, self::col($img, [255, 255, 255], 0), $sansBold, $leftPillText);

        // Family Code Crest Pill on Top Right
        $bbCode = imagettfbbox(46, 0, $sansBold, $cleanCode);
        $codeW = $bbCode !== false ? (int)abs($bbCode[2] - $bbCode[0]) : 280;
        $rightPillW = $codeW + 92;
        $rightPillX = $cardX + $cardW - 64 - $rightPillW;
        self::drawFilledRoundedRect($img, $rightPillX - 3, $headerY - 3, $rightPillX + $rightPillW + 3, $headerY + $pillH + 3, 54, [196, 158, 78], 0);
        self::drawFilledRoundedRect($img, $rightPillX, $headerY, $rightPillX + $rightPillW, $headerY + $pillH, 52, [246, 238, 220], 0);
        imagettftext($img, 46, 0, $rightPillX + 46, $headerY + 69, self::col($img, [107, 18, 38], 0), $sansBold, $cleanCode);

        // 4. Centred Hero Portrait Medallion (Massive mobile-first focal point)
        $avatarCx = $cx;
        $avatarCy = $cardY + 545;
        $avatarR = 340;

        // Decorative lateral gold flourish wings flanking the portrait medallion
        $wingY = $avatarCy;
        imagefilledrectangle($img, $cardX + 100, $wingY - 2, $avatarCx - $avatarR - 68, $wingY + 2, self::col($img, [212, 184, 128], 0));
        imagefilledrectangle($img, $avatarCx + $avatarR + 68, $wingY - 2, $cardX + $cardW - 100, $wingY + 2, self::col($img, [212, 184, 128], 0));
        imagefilledpolygon($img, [$avatarCx - $avatarR - 68, $wingY - 12, $avatarCx - $avatarR - 56, $wingY, $avatarCx - $avatarR - 68, $wingY + 12, $avatarCx - $avatarR - 80, $wingY], $diamondCol);
        imagefilledpolygon($img, [$avatarCx + $avatarR + 68, $wingY - 12, $avatarCx + $avatarR + 80, $wingY, $avatarCx + $avatarR + 68, $wingY + 12, $avatarCx + $avatarR + 56, $wingY], $diamondCol);

        // Soft warm shadow beneath medallion
        imagefilledellipse($img, $avatarCx + 6, $avatarCy + 16, ($avatarR + 38) * 2, ($avatarR + 38) * 2, self::col($img, [226, 214, 190], 0));
        // Outer 24k Gold Bezel Ring
        imagefilledellipse($img, $avatarCx, $avatarCy, ($avatarR + 30) * 2, ($avatarR + 30) * 2, self::col($img, [202, 160, 52], 0));
        // Middle Royal Bordeaux Inlay Ring
        imagefilledellipse($img, $avatarCx, $avatarCy, ($avatarR + 18) * 2, ($avatarR + 18) * 2, self::col($img, [107, 18, 38], 0));
        // Inner Warm Ivory Mat Ring
        imagefilledellipse($img, $avatarCx, $avatarCy, ($avatarR + 10) * 2, ($avatarR + 10) * 2, self::col($img, [253, 250, 243], 0));
        // Portrait disc backing
        imagefilledellipse($img, $avatarCx, $avatarCy, $avatarR * 2, $avatarR * 2, self::col($img, [107, 18, 38], 0));

        $drawn = self::drawCircularAvatar($img, $avatarName, $avatarCx, $avatarCy, $avatarR, $root);
        if (!$drawn) {
            $initials = self::initials($title);
            self::drawCenteredText($img, $initials, $cinzel, 174, $avatarCx, $avatarCy + 60, [253, 230, 138]);
        }

        // Date Ribbon Seal overlapping bottom of Portrait Medallion
        $dateSealText = $targetDate !== '' ? strtoupper($targetDate) : 'SPECIAL DATE';
        $bbDate = imagettfbbox(48, 0, $sansBold, $dateSealText);
        $dateTextW = $bbDate !== false ? (int)abs($bbDate[2] - $bbDate[0]) : 420;
        $sealW = (int)max(540, $dateTextW + 140);
        $sealH = 112;
        $sealX = $avatarCx - intdiv($sealW, 2);
        $sealY = $avatarCy + $avatarR - 42;

        self::drawFilledRoundedRect($img, $sealX - 4, $sealY - 4, $sealX + $sealW + 4, $sealY + $sealH + 4, 58, [202, 160, 52], 0);
        self::drawFilledRoundedRect($img, $sealX, $sealY, $sealX + $sealW, $sealY + $sealH, 56, [107, 18, 38], 0);
        self::drawCenteredText($img, $dateSealText, $sansBold, 48, $avatarCx, $sealY + 74, [255, 255, 255]);

        // 5. Decluttered, High-Legibility Editorial Typography Stack
        $contentMaxW = $cardW - 140; // 2180px full width

        // Pre-measure Countdown Eyebrow Pill (48pt bold)
        $badgeText = match ($daysRemaining) {
            0 => 'TODAY  •  HAPPY BIRTHDAY',
            1 => 'TOMORROW  •  SAVE THE DATE',
            default => 'IN ' . $daysRemaining . ' DAYS  •  SAVE THE DATE',
        };
        $bbBadge = imagettfbbox(48, 0, $sansBold, $badgeText);
        $badgeTextW = $bbBadge !== false ? (int)abs($bbBadge[2] - $bbBadge[0]) : 760;
        $badgeW = $badgeTextW + 120;
        $badgeH = 110;

        // Pre-measure Celebrant Display Headline in Playfair Display (152pt single line, or 124pt/108pt wrapped)
        $bbSingleTitle = imagettfbbox(152, 0, $playfair, $title);
        $singleTitleW = $bbSingleTitle !== false ? (int)abs($bbSingleTitle[2] - $bbSingleTitle[0]) : $contentMaxW + 1;
        if ($singleTitleW <= $contentMaxW) {
            $titleFontSize = 152;
            $titleLines = [$title];
            $titleLineH = 166;
        } else {
            $bbMedTitle = imagettfbbox(124, 0, $playfair, $title);
            $medTitleW = $bbMedTitle !== false ? (int)abs($bbMedTitle[2] - $bbMedTitle[0]) : $contentMaxW + 1;
            if ($medTitleW <= $contentMaxW) {
                $titleFontSize = 124;
                $titleLines = [$title];
                $titleLineH = 138;
            } else {
                $titleFontSize = 108;
                $titleLines = self::wrapText($title, $playfair, $titleFontSize, $contentMaxW, 2);
                $titleLineH = 122;
            }
        }
        $titleBlockH = count($titleLines) * $titleLineH;

        // Pre-measure Quote Box (92pt italic editorial typography, max 2 punchy lines)
        $quoteFontSize = 92;
        $quoteLineH = 126;
        $quoteBoxW = $contentMaxW - 50;
        $quoteBoxX = $cx - intdiv($quoteBoxW, 2);
        $quoteLines = self::wrapText('"' . $meaningfulMsg . '"', $cormorantItalic, $quoteFontSize, $quoteBoxW - 140, 2);
        $quoteCount = max(1, count($quoteLines));
        $quoteBoxH = max(320, 128 + ($quoteCount - 1) * $quoteLineH + $quoteFontSize);

        // Dynamically balance vertical rhythm between Date Seal bottom and Footer top
        $footY = $cardY + $cardH - 58;
        $stackTop = $sealY + $sealH + 56;
        $stackBottomLimit = $footY - 84;
        $fixedContentH = $badgeH + $titleBlockH + 14 + $quoteBoxH;
        $remainingSlack = max(120, $stackBottomLimit - $stackTop - $fixedContentH);
        $stepGap = intdiv($remainingSlack, 3);

        // Render Countdown Eyebrow Pill
        $badgeX = $cx - intdiv($badgeW, 2);
        $badgeY = $stackTop;
        self::drawFilledRoundedRect($img, $badgeX - 3, $badgeY - 3, $badgeX + $badgeW + 3, $badgeY + $badgeH + 3, 56, [217, 119, 6], 0);
        self::drawFilledRoundedRect($img, $badgeX, $badgeY, $badgeX + $badgeW, $badgeY + $badgeH, 54, [254, 243, 199], 0);
        self::drawCenteredText($img, $badgeText, $sansBold, 48, $cx, $badgeY + 73, [120, 53, 15]);
        $curY = $badgeY + $badgeH + max(36, $stepGap);

        // Render Celebrant Display Headline
        $headlineBaseline = $curY + $titleFontSize - 10;
        foreach ($titleLines as $tLine) {
            self::drawCenteredText($img, $tLine, $playfair, $titleFontSize, $cx, $headlineBaseline, [28, 25, 23]);
            self::drawCenteredText($img, $tLine, $playfair, $titleFontSize, $cx + 1, $headlineBaseline, [28, 25, 23]);
            $headlineBaseline += $titleLineH;
        }
        $curY += $titleBlockH + max(30, intdiv($stepGap * 3, 4));

        // Render Ornamental Burnished Gold Divider Rule with Centre Diamond
        $ruleW = 1440;
        $ruleY = $curY;
        imagefilledrectangle($img, $cx - intdiv($ruleW, 2), $ruleY, $cx - 24, $ruleY + 4, self::col($img, [202, 160, 52], 0));
        imagefilledrectangle($img, $cx + 24, $ruleY, $cx + intdiv($ruleW, 2), $ruleY + 4, self::col($img, [202, 160, 52], 0));
        imagefilledpolygon($img, [$cx, $ruleY - 12, $cx + 14, $ruleY + 2, $cx, $ruleY + 16, $cx - 14, $ruleY + 2], $diamondCol);
        $curY += 16 + max(36, $stepGap);

        // Render Full-Width Editorial Tribute Quote Panel
        $crimsonCol = self::col($img, [136, 19, 55], 0);
        self::drawFilledRoundedRect($img, $quoteBoxX, $curY, $quoteBoxX + $quoteBoxW, $curY + $quoteBoxH, 32, [245, 238, 222], 0);
        imagefilledrectangle($img, $quoteBoxX, $curY + 24, $quoteBoxX + 18, $curY + $quoteBoxH - 24, $crimsonCol);
        imagefilledrectangle($img, $quoteBoxX + $quoteBoxW - 18, $curY + 24, $quoteBoxX + $quoteBoxW, $curY + $quoteBoxH - 24, $crimsonCol);

        $qTotalTextH = ($quoteCount - 1) * $quoteLineH + $quoteFontSize;
        $qY = $curY + intdiv(max(0, $quoteBoxH - $qTotalTextH), 2) + $quoteFontSize - 10;
        foreach ($quoteLines as $qLine) {
            self::drawCenteredText($img, $qLine, $cormorantItalic, $quoteFontSize, $cx, $qY, [41, 37, 36]);
            self::drawCenteredText($img, $qLine, $cormorantItalic, $quoteFontSize, $cx + 1, $qY, [41, 37, 36]);
            $qY += $quoteLineH;
        }

        // 6. Card Bottom Heritage Watermark (42pt left-aligned; leaves right corner clear for Animate pill)
        $footLeft = 'FamilyPlatform  •  Family Historian';
        imagettftext($img, 42, 0, $cardX + 74, $footY, self::col($img, [120, 96, 68], 0), $sans, $footLeft);
    }

    /**
     * Detect whether a milestone_spotlight payload is a personal birthday.
     *
     * @param array<string, mixed> $data
     */
    private static function isBirthdayData(array $data): bool
    {
        if (!empty($data['is_birthday'])) {
            return true;
        }
        $hay = strtolower((string)($data['title'] ?? '') . ' ' . (string)($data['subtitle'] ?? ''));
        return str_contains($hay, 'birthday') && !str_contains($hay, 'anniversary');
    }

    /**
     * Studio-grade 3D party poster for birthdays.
     *
     * @param array<string, mixed> $data
     */
    private static function drawBirthdayPartyBody(GdImage $img, int $w, int $h, array $data, string $root, string $famCode): void
    {
        $title = self::stripEmojis(trim((string)($data['title'] ?? 'Family Birthday')));
        $celebrant = self::extractCelebrantName($title);
        $firstName = (string)(preg_split('/\s+/', $celebrant)[0] ?? $celebrant);
        $daysRemaining = max(0, (int)($data['days_remaining'] ?? 0));
        $targetDate = trim((string)($data['target_date'] ?? ''));

        [$scriptWord, $bigWord] = match (true) {
            $daysRemaining === 0 => ['Happy', 'BIRTHDAY!'],
            $daysRemaining === 1 => ['Party', 'TOMORROW!'],
            default => ['Get ready', 'TO PARTY!'],
        };
        $badgeText = match (true) {
            $daysRemaining === 0 => "TODAY'S THE DAY!",
            $daysRemaining === 1 => '1 DAY TO GO!',
            default => $daysRemaining . ' DAYS TO GO!',
        };
        $lines = $daysRemaining === 0
            ? [
                "Cake first, questions later! Send {$firstName} some birthday love below.",
                "Another lap around the sun! Drop {$firstName} a birthday wish below.",
                "Officially one year more fabulous. Leave {$firstName} a shout-out!",
                "Candles lit, music on! Tell {$firstName} why they are brilliant.",
                "Party hats on, family! Flood {$firstName}'s comments with love.",
            ]
            : [
                "Psst... get your wishes ready. {$firstName}'s big day is nearly here!",
                "Countdown on! Start planning something special for {$firstName}.",
            ];
        $customMsg = self::stripEmojis(trim((string)($data['custom_message'] ?? '')));
        $callout = $customMsg !== '' ? $customMsg : $lines[(int)sprintf('%u', crc32($title . $targetDate)) % count($lines)];

        self::drawStudioRevealLayout($img, $w, $h, $data, $root, $famCode, [
            'backdrop' => 'birthday_party_backdrop.jpg',
            'fallback_top' => [112, 26, 117],
            'fallback_bottom' => [46, 16, 101],
            'scrim' => [28, 7, 56],
            'accent_ring' => [244, 114, 182],
            'badge_bg' => [157, 23, 77],
            'script' => $scriptWord,
            'headline' => $bigWord,
            'badge' => $badgeText,
            'callout' => $callout,
            'cinema_frame' => false,
        ]);
    }

    /**
     * Studio-grade Day-0 Signed Group Greeting Card reveal poster.
     *
     * @param array<string, mixed> $data
     */
    private static function drawGroupCardRevealBody(GdImage $img, int $w, int $h, array $data, string $root, string $famCode): void
    {
        $title = self::stripEmojis(trim((string)($data['title'] ?? 'Family Celebration')));
        $celebrant = self::extractCelebrantName($title);
        $isAnniversary = strtolower((string)($data['milestone_type'] ?? '')) === 'anniversary'
            || str_contains(strtolower($title), 'anniversary');
        $sigCount = isset($data['signature_count']) && is_numeric($data['signature_count']) ? (int)$data['signature_count'] : 0;
        $badgeText = $sigCount > 0
            ? ('SIGNED BY ' . $sigCount . ' ' . ($sigCount === 1 ? 'RELATIVE' : 'RELATIVES'))
            : 'SIGNED WITH LOVE BY FAMILY';

        self::drawStudioRevealLayout($img, $w, $h, $data, $root, $famCode, [
            'backdrop' => 'group_card_reveal_backdrop.jpg',
            'fallback_top' => [107, 18, 38],
            'fallback_bottom' => [46, 16, 101],
            'scrim' => [36, 8, 28],
            'accent_ring' => [217, 119, 6],
            'badge_bg' => [136, 19, 55],
            'script' => 'Surprise!',
            'headline' => 'SIGNED CARD',
            'badge' => $badgeText,
            'callout' => $isAnniversary
                ? "Open {$celebrant}'s family anniversary card to read every heartfelt note."
                : "Open {$celebrant}'s family birthday card to read every heartfelt note.",
            'cinema_frame' => false,
        ]);
    }

    /**
     * Studio-grade Day-0 Goodwill Video Cinema reveal poster.
     *
     * @param array<string, mixed> $data
     */
    private static function drawGoodwillVideoRevealBody(GdImage $img, int $w, int $h, array $data, string $root, string $famCode): void
    {
        $title = self::stripEmojis(trim((string)($data['title'] ?? 'Family Celebration')));
        $celebrant = self::extractCelebrantName($title);
        $isAnniversary = strtolower((string)($data['milestone_type'] ?? '')) === 'anniversary'
            || str_contains(strtolower($title), 'anniversary');
        $vidCount = isset($data['video_count']) && is_numeric($data['video_count']) ? (int)$data['video_count'] : 0;
        $badgeText = $vidCount > 0
            ? ($vidCount . ' VIDEO ' . ($vidCount === 1 ? 'TRIBUTE' : 'TRIBUTES'))
            : 'GOODWILL CINEMA PREMIERE';

        self::drawStudioRevealLayout($img, $w, $h, $data, $root, $famCode, [
            'backdrop' => 'goodwill_video_reveal_backdrop.jpg',
            'fallback_top' => [49, 46, 129],
            'fallback_bottom' => [15, 23, 42],
            'scrim' => [18, 12, 46],
            'accent_ring' => [236, 72, 153],
            'badge_bg' => [109, 40, 217],
            'script' => 'Lights, Camera...',
            'headline' => 'VIDEO TRIBUTES',
            'badge' => $badgeText,
            'callout' => $isAnniversary
                ? "Hit play to watch heartfelt anniversary videos recorded for {$celebrant}."
                : "Hit play to watch heartfelt birthday videos recorded for {$celebrant}.",
            'cinema_frame' => true,
        ]);
    }

    private static function extractCelebrantName(string $title): string
    {
        $clean = trim((string)preg_replace("/(?:'s|’s)?\s+(?:birthday|anniversary|wedding|celebration).*$/iu", '', $title));
        return $clean !== '' ? $clean : $title;
    }

    /**
     * Shared studio reveal layout for birthday, group-card, and goodwill-video posters.
     *
     * @param array<string, mixed> $data
     * @param array{
     *   backdrop: string,
     *   fallback_top: array{0:int,1:int,2:int},
     *   fallback_bottom: array{0:int,1:int,2:int},
     *   scrim: array{0:int,1:int,2:int},
     *   accent_ring: array{0:int,1:int,2:int},
     *   badge_bg: array{0:int,1:int,2:int},
     *   script: string,
     *   headline: string,
     *   badge: string,
     *   callout: string,
     *   cinema_frame: bool
     * } $cfg
     */
    private static function drawStudioRevealLayout(GdImage $img, int $w, int $h, array $data, string $root, string $famCode, array $cfg): void
    {
        $display = self::font('sans_bold');
        $playfair = self::font('playfair');
        $script = self::font('script');

        $title = self::stripEmojis(trim((string)($data['title'] ?? 'Family Birthday')));
        $celebrant = self::extractCelebrantName($title);
        $targetDate = trim((string)($data['target_date'] ?? ''));
        $ts = $targetDate !== '' ? strtotime($targetDate) : false;
        $dateLabel = $ts !== false ? strtoupper(date('j F', $ts)) : '';
        $age = isset($data['age']) && is_numeric($data['age']) ? (int)$data['age'] : 0;
        $cleanCode = '#' . ltrim(strtoupper(trim($famCode !== '' ? $famCode : 'FAMILY')), '#');

        $gold = [253, 224, 71];
        $champagne = [254, 243, 199];
        $white = [255, 255, 255];
        $scrim = $cfg['scrim'];

        // 1. Studio 3D backdrop with gradient fallback
        $backdropPath = $root . '/resources/images/' . $cfg['backdrop'];
        $bgLoaded = false;
        if (is_file($backdropPath)) {
            $bg = @imagecreatefromjpeg($backdropPath);
            if ($bg !== false) {
                $bw = imagesx($bg);
                $bh = imagesy($bg);
                $scale = max($w / $bw, $h / $bh);
                $dw = (int)round($bw * $scale);
                $dh = (int)round($bh * $scale);
                imagecopyresampled($img, $bg, (int)round(($w - $dw) / 2), (int)round(($h - $dh) / 2), 0, 0, $dw, $dh, $bw, $bh);
                imagedestroy($bg);
                $bgLoaded = true;
            }
        }
        if (!$bgLoaded) {
            self::drawGradientBackground($img, $w, $h, $cfg['fallback_top'], $cfg['fallback_bottom']);
        }

        // Top & bottom scrims for crisp headline/footer legibility
        for ($y = 0; $y < 520; $y++) {
            $a = (int)(86 + (127 - 86) * ($y / 520));
            imageline($img, 0, $y, $w, $y, self::col($img, $scrim, $a));
        }
        for ($y = $h - 520; $y < $h; $y++) {
            $a = (int)(127 - (127 - 78) * (($y - ($h - 520)) / 520));
            imageline($img, 0, $y, $w, $y, self::col($img, $scrim, $a));
        }

        $cx = intdiv($w, 2);
        $avatarCy = 1085;
        $avatarR = $cfg['cinema_frame'] ? 305 : 340;

        // 2. Top Headline: Script kicker + Editorial display title
        self::drawCenteredText($img, $cfg['script'], $script, 158, $cx + 4, 290, $scrim);
        self::drawCenteredText($img, $cfg['script'], $script, 158, $cx, 284, $gold);

        $bigSize = self::fitFontSize($cfg['headline'], $playfair, 174, 1560);
        for ($d = 10; $d > 0; $d -= 2) {
            self::drawCenteredText($img, $cfg['headline'], $playfair, $bigSize, $cx + $d, 510 + $d, $scrim);
        }
        self::drawCenteredText($img, $cfg['headline'], $playfair, $bigSize, $cx, 510, $white);

        // Optional widescreen cinema stage frame behind the portrait (Goodwill Video card)
        if ($cfg['cinema_frame']) {
            $fX1 = 360;
            $fX2 = $w - 360;
            $fY1 = 685;
            $fY2 = 1465;
            self::drawFilledRoundedRect($img, $fX1 + 10, $fY1 + 16, $fX2 + 10, $fY2 + 16, 48, [8, 4, 24], 55);
            self::drawFilledRoundedRect($img, $fX1 - 3, $fY1 - 3, $fX2 + 3, $fY2 + 3, 50, $gold, 35);
            self::drawFilledRoundedRect($img, $fX1, $fY1, $fX2, $fY2, 48, [18, 12, 42], 24);
        }

        // 3. Soft smooth ambient halo + double bezel portrait medallion
        for ($r = $avatarR + 170; $r > $avatarR + 30; $r -= 4) {
            $alpha = (int)min(126, 121 + (($r - $avatarR) / 170) * 5);
            imagefilledellipse($img, $cx, $avatarCy, $r * 2, $r * 2, self::col($img, $gold, $alpha));
        }

        imagefilledellipse($img, $cx + 8, $avatarCy + 18, ($avatarR + 44) * 2, ($avatarR + 44) * 2, self::col($img, $scrim, 65));
        imagefilledellipse($img, $cx, $avatarCy, ($avatarR + 32) * 2, ($avatarR + 32) * 2, self::col($img, [234, 179, 8], 0));
        imagefilledellipse($img, $cx, $avatarCy, ($avatarR + 18) * 2, ($avatarR + 18) * 2, self::col($img, $white, 0));
        imagefilledellipse($img, $cx, $avatarCy, ($avatarR + 7) * 2, ($avatarR + 7) * 2, self::col($img, $cfg['accent_ring'], 0));
        imagefilledellipse($img, $cx, $avatarCy, $avatarR * 2, $avatarR * 2, self::col($img, $scrim, 0));

        $avatarName = trim((string)($data['avatar'] ?? ''));
        if (!self::drawCircularAvatar($img, $avatarName, $cx, $avatarCy, $avatarR, $root)) {
            self::drawCenteredText($img, self::initials($celebrant), $playfair, 174, $cx, $avatarCy + 64, $champagne);
        }

        // Play button medallion on the lower-right rim of the portrait (keeps face unobstructed)
        if ($cfg['cinema_frame']) {
            $px = $cx + $avatarR - 22;
            $py = $avatarCy + $avatarR - 72;
            imagefilledellipse($img, $px + 6, $py + 10, 178, 178, self::col($img, $scrim, 55));
            imagefilledellipse($img, $px, $py, 170, 170, self::col($img, $white, 14));
            imagefilledellipse($img, $px, $py, 142, 142, self::col($img, [219, 39, 119], 0));
            imagefilledpolygon($img, [
                $px - 20, $py - 34,
                $px + 38, $py,
                $px - 20, $py + 34,
            ], self::col($img, $white, 0));
        }

        // 4. Pill seal overlapping bottom of portrait / cinema frame
        $bbBadge = imagettfbbox(40, 0, $display, $cfg['badge']);
        $badgeW = ($bbBadge !== false ? (int)abs($bbBadge[2] - $bbBadge[0]) : 440) + 110;
        $badgeH = 90;
        $badgeX = $cx - intdiv($badgeW, 2);
        $badgeY = ($cfg['cinema_frame'] ? 1465 : ($avatarCy + $avatarR)) - 34;
        self::drawFilledRoundedRect($img, $badgeX + 6, $badgeY + 10, $badgeX + $badgeW + 6, $badgeY + $badgeH + 10, 45, $scrim, 55);
        self::drawFilledRoundedRect($img, $badgeX - 4, $badgeY - 4, $badgeX + $badgeW + 4, $badgeY + $badgeH + 4, 49, $gold, 0);
        self::drawFilledRoundedRect($img, $badgeX, $badgeY, $badgeX + $badgeW, $badgeY + $badgeH, 45, $cfg['badge_bg'], 0);
        self::drawCenteredText($img, $cfg['badge'], $display, 40, $cx, $badgeY + 59, $white);

        // Optional milestone age seal (top-right of portrait) — only when explicitly passed
        if (!$cfg['cinema_frame'] && $age > 0 && $age < 130) {
            $ax = $cx + $avatarR - 20;
            $ay = $avatarCy - $avatarR + 60;
            imagefilledellipse($img, $ax + 6, $ay + 10, 230, 230, self::col($img, $scrim, 55));
            imagefilledellipse($img, $ax, $ay, 224, 224, self::col($img, $gold, 0));
            imagefilledellipse($img, $ax, $ay, 202, 202, self::col($img, $scrim, 0));
            self::drawCenteredText($img, 'TURNS', $display, 30, $ax, $ay - 28, $champagne);
            self::drawCenteredText($img, (string)$age, $playfair, 86, $ax, $ay + 58, $gold);
        }

        // 5. Frosted Glassmorphic Name Banner
        $ribY1 = $badgeY + $badgeH + 42;
        $ribY2 = $ribY1 + 186;
        $nameSize = self::fitFontSize($celebrant, $playfair, 112, 1520);
        $bbName = imagettfbbox($nameSize, 0, $playfair, $celebrant);
        $nameW = $bbName !== false ? (int)abs($bbName[2] - $bbName[0]) : 1100;
        $ribHalf = (int)max(560, intdiv($nameW, 2) + 120);
        $ribX1 = $cx - $ribHalf;
        $ribX2 = $cx + $ribHalf;

        self::drawFilledRoundedRect($img, $ribX1 + 8, $ribY1 + 14, $ribX2 + 8, $ribY2 + 14, 42, $scrim, 55);
        self::drawFilledRoundedRect($img, $ribX1 - 3, $ribY1 - 3, $ribX2 + 3, $ribY2 + 3, 45, $gold, 30);
        self::drawFilledRoundedRect($img, $ribX1, $ribY1, $ribX2, $ribY2, 42, $scrim, 14);
        self::drawCenteredText($img, $celebrant, $playfair, $nameSize, $cx, $ribY1 + intdiv($ribY2 - $ribY1, 2) + (int)($nameSize * 0.36), $white);

        // 6. Narrowed Frosted Warm-Ivory Callout Card (keeps perimeter art clear)
        $bubbleX1 = 420;
        $bubbleX2 = $w - 420;
        $bubbleY1 = $ribY2 + 42;
        $bubbleLines = self::wrapText($cfg['callout'], $display, 44, $bubbleX2 - $bubbleX1 - 120, 2);
        $bubbleY2 = $bubbleY1 + 80 + count($bubbleLines) * 70;

        self::drawFilledRoundedRect($img, $bubbleX1 + 8, $bubbleY1 + 14, $bubbleX2 + 8, $bubbleY2 + 14, 44, $scrim, 60);
        self::drawFilledRoundedRect($img, $bubbleX1 - 2, $bubbleY1 - 2, $bubbleX2 + 2, $bubbleY2 + 2, 46, $gold, 40);
        self::drawFilledRoundedRect($img, $bubbleX1, $bubbleY1, $bubbleX2, $bubbleY2, 44, [254, 249, 242], 6);
        $ly = $bubbleY1 + 88;
        foreach ($bubbleLines as $line) {
            self::drawCenteredText($img, $line, $display, 44, $cx, $ly, $scrim);
            $ly += 70;
        }

        // 7. Footer chip (left-aligned; bottom-right kept clear for the Animate pill)
        $footer = $cleanCode . ($dateLabel !== '' ? '   •   ' . $dateLabel : '');
        $bbFoot = imagettfbbox(36, 0, $display, $footer);
        $footW = $bbFoot !== false ? (int)abs($bbFoot[2] - $bbFoot[0]) : 580;
        self::drawFilledRoundedRect($img, 90, $h - 160, 90 + $footW + 76, $h - 76, 42, $scrim, 28);
        imagettftext($img, 36, 0, 128, $h - 103, self::col($img, $champagne, 0), $display, $footer);
    }

    /**
     * Largest font size (<= $max) at which $text fits inside $maxWidth.
     */
    private static function fitFontSize(string $text, string $font, int $max, int $maxWidth): int
    {
        for ($size = $max; $size > 40; $size -= 4) {
            $bb = imagettfbbox($size, 0, $font, $text);
            if ($bb !== false && abs($bb[2] - $bb[0]) <= $maxWidth) {
                return $size;
            }
        }
        return 40;
    }

    /**
     * @param array<string, mixed> $palette
     */
    private static function drawFooter(GdImage $img, int $w, int $h, string $famCode, array $palette): void
    {
        $sans = self::font('sans');
        $left = 'FamilyPlatform  •  Family Historian';
        $right = 'Private Family Timeline';

        imagettftext($img, 30, 0, 110, $h - 84, self::col($img, [226, 232, 240], 20), $sans, $left);
        $bb = imagettfbbox(30, 0, $sans, $right);
        $rw = $bb !== false ? abs($bb[2] - $bb[0]) : 310;
        imagettftext($img, 30, 0, $w - 110 - $rw, $h - 84, self::col($img, [226, 232, 240], 20), $sans, $right);
    }

    /**
     * Safely load and draw a circular member avatar from resources/images/profile/ or public/uploads/.
     */
    private static function drawCircularAvatar(GdImage $dst, string $avatarName, int $cx, int $cy, int $radius, string $root): bool
    {
        $clean = basename(trim($avatarName));
        if ($clean === '') {
            return false;
        }

        // If SVG, check for corresponding PNG raster fallback
        if (str_ends_with(strtolower($clean), '.svg')) {
            $pngCandidate = substr($clean, 0, -4) . '.png';
            if (is_file($root . '/resources/images/profile/' . $pngCandidate)) {
                $clean = $pngCandidate;
            } elseif (is_file($root . '/public/uploads/' . $pngCandidate)) {
                $clean = $pngCandidate;
            } else {
                return false;
            }
        }

        $path = $root . '/resources/images/profile/' . $clean;
        if (!is_file($path)) {
            $path = $root . '/public/uploads/' . $clean;
            if (!is_file($path)) {
                return false;
            }
        }

        $info = @getimagesize($path);
        if (!is_array($info)) {
            return false;
        }

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if ($src === false) {
            return false;
        }

        $sw = imagesx($src);
        $sh = imagesy($src);
        $side = min($sw, $sh);
        $sx = (int)(($sw - $side) / 2);
        $sy = (int)(($sh - $side) / 2);
        $diam = max(1, $radius * 2);

        $tmp = imagecreatetruecolor($diam, $diam);
        if ($tmp === false) {
            imagedestroy($src);
            return false;
        }
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        imagecopyresampled($tmp, $src, 0, 0, $sx, $sy, $diam, $diam, $side, $side);
        imagedestroy($src);

        // Copy pixels inside circle preserving alpha
        $rSq = $radius * $radius;
        for ($py = 0; $py < $diam; $py++) {
            $dy = $py - $radius;
            for ($px = 0; $px < $diam; $px++) {
                $dx = $px - $radius;
                if (($dx * $dx + $dy * $dy) <= $rSq) {
                    $rgb = imagecolorat($tmp, $px, $py);
                    if ($rgb !== false) {
                        $alpha = ($rgb >> 24) & 0x7F;
                        if ($alpha < 127) {
                            $r = ($rgb >> 16) & 0xFF;
                            $g = ($rgb >> 8) & 0xFF;
                            $b = $rgb & 0xFF;
                            $col = imagecolorallocatealpha($dst, $r, $g, $b, $alpha);
                            if ($col !== false) {
                                imagesetpixel($dst, $cx - $radius + $px, $cy - $radius + $py, $col);
                            }
                        }
                    }
                }
            }
        }

        imagedestroy($tmp);
        return true;
    }

    /**
     * @param array{0:int,1:int,2:int} $top
     * @param array{0:int,1:int,2:int} $bottom
     */
    private static function drawGradientBackground(GdImage $img, int $w, int $h, array $top, array $bottom): void
    {
        for ($y = 0; $y < $h; $y++) {
            $t = $y / max(1, $h - 1);
            $r = max(0, min(255, (int)round($top[0] + ($bottom[0] - $top[0]) * $t)));
            $g = max(0, min(255, (int)round($top[1] + ($bottom[1] - $top[1]) * $t)));
            $b = max(0, min(255, (int)round($top[2] + ($bottom[2] - $top[2]) * $t)));
            $col = imagecolorallocate($img, $r, $g, $b);
            if ($col !== false) {
                imageline($img, 0, $y, $w, $y, $col);
            }
        }
    }

    /**
     * Composite curated heritage texture from modernman00/shared-lib poster-assets
     * with a dark readability scrim so typography maintains WCAG AA/AAA contrast.
     *
     * @param array{0:int,1:int,2:int} $scrimRgb
     */
    private static function compositeSharedPosterBackdrop(GdImage $img, int $w, int $h, string $pillar, string $root, array $scrimRgb): void
    {
        $assetName = match ($pillar) {
            'union_milestones' => 'bg_crimson_velvet_floral.jpg',
            'monthly_birthdays', 'family_tree_roots', 'milestone_spotlight' => 'bg_family_golden_jubilee.jpg',
            default => 'bg_vip_gold_lounge.jpg',
        };
        $path = $root . '/vendor/modernman00/shared-lib/resources/poster-assets/' . $assetName;
        if (!is_file($path)) {
            return;
        }
        $bg = @imagecreatefromjpeg($path);
        if ($bg === false) {
            return;
        }
        $bw = imagesx($bg);
        $bh = imagesy($bg);
        $scale = max($w / $bw, $h / $bh);
        $dw = (int)round($bw * $scale);
        $dh = (int)round($bh * $scale);
        $dx = (int)round(($w - $dw) / 2);
        $dy = (int)round(($h - $dh) / 2);
        imagecopyresampled($img, $bg, $dx, $dy, 0, 0, $dw, $dh, $bw, $bh);
        // Apply 78% opacity dark scrim so white/gold typography pops cleanly
        imagefilledrectangle($img, 0, 0, $w, $h, self::col($img, $scrimRgb, 28));
        imagedestroy($bg);
    }

    /**
     * @param array{0:int,1:int,2:int} $accent
     */
    private static function drawAmbientGlow(GdImage $img, int $w, int $h, array $accent): void
    {
        for ($r = 900; $r > 100; $r -= 60) {
            $alpha = (int)min(125, 114 + ($r / 900) * 12);
            imagefilledellipse($img, $w - 220, 180, $r, $r, self::col($img, $accent, $alpha));
        }
    }

    /**
     * @param array{0:int,1:int,2:int} $rgb
     */
    private static function drawFilledRoundedRect(GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, array $rgb, int $alpha): void
    {
        $c = self::col($img, $rgb, $alpha);
        $r = max(1, min($r, intdiv(max(2, $x2 - $x1), 2), intdiv(max(2, $y2 - $y1), 2)));
        // Center strip + non-overlapping left/right strips + 4 quarter-circle arcs (zero double-blending)
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $c);
        if ($y1 + $r <= $y2 - $r) {
            imagefilledrectangle($img, $x1, $y1 + $r, $x1 + $r - 1, $y2 - $r, $c);
            imagefilledrectangle($img, $x2 - $r + 1, $y1 + $r, $x2, $y2 - $r, $c);
        }
        imagefilledarc($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, 180, 270, $c, IMG_ARC_PIE);
        imagefilledarc($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, 270, 360, $c, IMG_ARC_PIE);
        imagefilledarc($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, 90, 180, $c, IMG_ARC_PIE);
        imagefilledarc($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, 0, 90, $c, IMG_ARC_PIE);
    }

    /**
     * @param array{0:int,1:int,2:int} $rgb
     */
    private static function drawRoundedRectOutline(GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, array $rgb, int $alpha, int $thickness): void
    {
        $c = self::col($img, $rgb, $alpha);
        imagesetthickness($img, $thickness);
        imageline($img, $x1 + $r, $y1, $x2 - $r, $y1, $c);
        imageline($img, $x1 + $r, $y2, $x2 - $r, $y2, $c);
        imageline($img, $x1, $y1 + $r, $x1, $y2 - $r, $c);
        imageline($img, $x2, $y1 + $r, $x2, $y2 - $r, $c);
        imagearc($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, 180, 270, $c);
        imagearc($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, 270, 360, $c);
        imagearc($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, 90, 180, $c);
        imagearc($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, 0, 90, $c);
        imagesetthickness($img, 1);
    }

    /**
     * @param array{0:int,1:int,2:int} $rgb
     */
    private static function drawCenteredText(GdImage $img, string $text, string $font, int $size, int $cx, int $baselineY, array $rgb): void
    {
        $bb = imagettfbbox($size, 0, $font, $text);
        $tw = $bb !== false ? abs($bb[2] - $bb[0]) : 0;
        $x = $cx - (int)($tw / 2);
        imagettftext($img, $size, 0, $x, $baselineY, self::col($img, $rgb, 0), $font, $text);
    }

    /**
     * @param array{0:int,1:int,2:int} $rgb
     */
    private static function col(GdImage $img, array $rgb, int $alpha): int
    {
        $r = max(0, min(255, $rgb[0]));
        $g = max(0, min(255, $rgb[1]));
        $b = max(0, min(255, $rgb[2]));
        $allocated = imagecolorallocatealpha($img, $r, $g, $b, max(0, min(127, $alpha)));
        return $allocated !== false ? $allocated : 0;
    }

    private static function font(string $key): string
    {
        $root = dirname(__DIR__, 2);
        $festive = $root . '/resources/fonts/festive/';
        $mpdf = $root . '/vendor/mpdf/mpdf/ttfonts/';

        $candidates = match ($key) {
            'playfair' => [$festive . 'PlayfairDisplay.ttf', $mpdf . 'DejaVuSerif-Bold.ttf', $mpdf . 'DejaVuSerif.ttf'],
            'serif_bold' => [$mpdf . 'DejaVuSerif-Bold.ttf', $festive . 'PlayfairDisplay.ttf', $mpdf . 'DejaVuSerif.ttf'],
            'serif_italic' => [$mpdf . 'DejaVuSerif-Italic.ttf', $festive . 'CormorantGaramond-Italic.ttf'],
            'cormorant_italic' => [$festive . 'CormorantGaramond-Italic.ttf', $mpdf . 'DejaVuSerif-Italic.ttf'],
            'cinzel' => [$festive . 'Cinzel.ttf', $mpdf . 'DejaVuSerif-Bold.ttf'],
            'sans_bold' => [$mpdf . 'DejaVuSans-Bold.ttf', $mpdf . 'FreeSansBold.ttf'],
            'condensed_bold' => [$mpdf . 'DejaVuSansCondensed-Bold.ttf', $mpdf . 'DejaVuSans-Bold.ttf'],
            'script' => [$festive . 'GreatVibes-Regular.ttf', $festive . 'CormorantGaramond-Italic.ttf', $mpdf . 'DejaVuSerif-Italic.ttf'],
            default => [$mpdf . 'DejaVuSans.ttf', $mpdf . 'FreeSans.ttf', $festive . 'Montserrat.ttf'],
        };

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return $mpdf . 'DejaVuSans.ttf';
    }

    private static function initials(string $name): string
    {
        $clean = (string)preg_replace("/(?:'s\s+)?(?:birthday|anniversary|wedding|celebration|milestone|gathering|event)\b.*$/iu", '', trim($name));
        $clean = trim($clean !== '' ? $clean : $name);
        $parts = preg_split('/[\s&]+/', $clean);
        if (!is_array($parts) || empty($parts)) {
            return 'FM';
        }
        $parts = array_values(array_filter($parts, static fn(string $p): bool => $p !== ''));
        if (empty($parts)) {
            return 'FM';
        }
        $first = mb_substr($parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
        return mb_strtoupper($first . $last);
    }

    private static function truncateText(string $text, string $font, int $size, int $maxWidth): string
    {
        $bb = imagettfbbox($size, 0, $font, $text);
        if ($bb !== false && abs($bb[2] - $bb[0]) <= $maxWidth) {
            return $text;
        }
        $len = mb_strlen($text);
        while ($len > 3) {
            $len--;
            $cand = mb_substr($text, 0, $len) . '…';
            $cBb = imagettfbbox($size, 0, $font, $cand);
            if ($cBb !== false && abs($cBb[2] - $cBb[0]) <= $maxWidth) {
                return $cand;
            }
        }
        return $text;
    }

    /**
     * @return array<int, string>
     */
    private static function wrapText(string $text, string $font, int $size, int $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/', trim($text));
        if (!is_array($words) || empty($words)) {
            return [];
        }
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $try = $current === '' ? $word : ($current . ' ' . $word);
            $bb = imagettfbbox($size, 0, $font, $try);
            $w = $bb !== false ? abs($bb[2] - $bb[0]) : 0;
            if ($w <= $maxWidth) {
                $current = $try;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                    if (count($lines) >= $maxLines) {
                        $lines[$maxLines - 1] = self::truncateText($lines[$maxLines - 1] . '…', $font, $size, $maxWidth);
                        return $lines;
                    }
                }
                $wordBb = imagettfbbox($size, 0, $font, $word);
                $wordW = $wordBb !== false ? abs($wordBb[2] - $wordBb[0]) : 0;
                $current = $wordW > $maxWidth ? self::truncateText($word, $font, $size, $maxWidth) : $word;
            }
        }
        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = self::truncateText($current, $font, $size, $maxWidth);
        }
        return $lines;
    }

    /**
     * Strip raw media paths, URLs, emojis, and HTML from spotlight excerpts before rendering.
     */
    private static function sanitiseExcerpt(string $raw): string
    {
        $clean = (string)preg_replace('#https?://[^\s]+#i', '', $raw);
        $clean = (string)preg_replace('#/?resources/(?:videos|images|audio)/[^\s]+#i', '', $clean);
        $clean = self::stripEmojis(strip_tags($clean));
        $clean = trim((string)preg_replace('/\s+/', ' ', $clean));
        return $clean !== '' ? $clean : 'A cherished family memory shared on the timeline.';
    }

    /**
     * Strip supplemental emoji and pictograph codepoints that lack glyphs in serif/sans TTF fonts
     * so GD FreeType never renders tofu boxes ("Ð▯▯").
     */
    private static function stripEmojis(string $text): string
    {
        $clean = (string)preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE00}-\x{FE0F}\x{200D}]+/u', '', $text);
        return trim((string)preg_replace('/\s{2,}/u', ' ', $clean));
    }
}
