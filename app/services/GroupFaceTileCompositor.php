<?php

declare(strict_types=1);

namespace App\services;

/**
 * Backward-compatible FamilyPlatform facade for the shared Per-Face Crop & Feathered Compositor.
 * Canonical source of truth lives in `modernman00/shared-lib` (`\Src\Media\LivingMotion\GroupFaceTileCompositor`).
 */
final class GroupFaceTileCompositor extends \Src\Media\LivingMotion\GroupFaceTileCompositor
{
    public const MAX_FACE_TILES = 10;
    public const MAX_GROUP_TILE_FACES = 10;

    /**
     * Sanitise, clamp, deduplicate (IoU > 0.55), sort left-to-right, and cap up to 10 normalized [0..1] face boxes.
     * Supports array items ({x, y, w, h}, {x, y, width, height}, or [x, y, w, h]) and JSON strings.
     *
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    public static function sanitiseFaceBoxes(mixed $raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                return [];
            }
            $raw = $decoded;
        }
        if (!is_array($raw) || empty($raw)) {
            return [];
        }

        /** @var list<array{x: float, y: float, w: float, h: float, area: float, cx: float}> $candidates */
        $candidates = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rx = $item['x'] ?? ($item[0] ?? null);
            $ry = $item['y'] ?? ($item[1] ?? null);
            $rw = $item['w'] ?? ($item['width'] ?? ($item[2] ?? null));
            $rh = $item['h'] ?? ($item['height'] ?? ($item[3] ?? null));
            if (!is_numeric($rx) || !is_numeric($ry) || !is_numeric($rw) || !is_numeric($rh)) {
                continue;
            }
            $x = (float)$rx;
            $y = (float)$ry;
            $w = (float)$rw;
            $h = (float)$rh;
            if (!is_finite($x) || !is_finite($y) || !is_finite($w) || !is_finite($h)) {
                continue;
            }
            if ($w < 0.03 || $h < 0.03 || ($w > 0.92 && $h > 0.92)) {
                continue;
            }

            $x = max(0.0, min(0.97, $x));
            $y = max(0.0, min(0.97, $y));
            $w = max(0.03, min(1.0 - $x, $w));
            $h = max(0.03, min(1.0 - $y, $h));
            if ($w < 0.03 || $h < 0.03) {
                continue;
            }

            $candidates[] = [
                'x'    => round($x, 5),
                'y'    => round($y, 5),
                'w'    => round($w, 5),
                'h'    => round($h, 5),
                'area' => $w * $h,
                'cx'   => $x + ($w * 0.5),
            ];
        }

        if ($candidates === []) {
            return [];
        }

        usort($candidates, static fn(array $a, array $b): int => $b['area'] <=> $a['area']);
        /** @var list<array{x: float, y: float, w: float, h: float, area: float, cx: float}> $deduped */
        $deduped = [];
        foreach ($candidates as $cand) {
            $duplicate = false;
            foreach ($deduped as $kept) {
                $ix0 = max($cand['x'], $kept['x']);
                $iy0 = max($cand['y'], $kept['y']);
                $ix1 = min($cand['x'] + $cand['w'], $kept['x'] + $kept['w']);
                $iy1 = min($cand['y'] + $cand['h'], $kept['y'] + $kept['h']);
                $inter = max(0.0, $ix1 - $ix0) * max(0.0, $iy1 - $iy0);
                $union = ($cand['w'] * $cand['h']) + ($kept['w'] * $kept['h']) - $inter;
                if ($inter > 0.0 && $union > 1e-9 && ($inter / $union) > 0.55) {
                    $duplicate = true;
                    break;
                }
            }
            if (!$duplicate) {
                $deduped[] = $cand;
            }
        }

        usort($deduped, static fn(array $a, array $b): int => $a['cx'] <=> $b['cx']);
        $capped = array_slice($deduped, 0, self::MAX_FACE_TILES);

        $out = [];
        foreach ($capped as $b) {
            $out[] = [
                'x' => $b['x'],
                'y' => $b['y'],
                'w' => $b['w'],
                'h' => $b['h'],
            ];
        }

        return $out;
    }

    /**
     * Check whether detected group faces (2 to 8 faces) can be composited cleanly with Voronoi + Gaussian tiles.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     */
    public static function canCompositeGroupFaceTiles(array $faceBoxes, int $imgW, int $imgH): bool
    {
        $n = count($faceBoxes);
        if ($n < 2 || $n > self::MAX_FACE_TILES || $imgW < 64 || $imgH < 64) {
            return false;
        }

        for ($i = 0; $i < $n; $i++) {
            $cxi = ($faceBoxes[$i]['x'] + ($faceBoxes[$i]['w'] * 0.5)) * $imgW;
            $cyi = ($faceBoxes[$i]['y'] + ($faceBoxes[$i]['h'] * 0.5)) * $imgH;
            for ($j = $i + 1; $j < $n; $j++) {
                $cxj = ($faceBoxes[$j]['x'] + ($faceBoxes[$j]['w'] * 0.5)) * $imgW;
                $cyj = ($faceBoxes[$j]['y'] + ($faceBoxes[$j]['h'] * 0.5)) * $imgH;
                if (hypot($cxj - $cxi, $cyj - $cyi) < 10.0) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Deterministic staggered expression onset offsets clamped strictly inside 0.15s-0.40s per subject.
     *
     * @return list<float>
     */
    public static function computeStaggerOffsetsSec(int $faceCount, float $stepSec = 0.28): array
    {
        $n = max(0, min(self::MAX_FACE_TILES, $faceCount));
        $effectiveStep = ($n >= 2 && abs($stepSec - 0.28) < 1e-6)
            ? min(0.36, max(0.18, round(1.65 / max(1, $n - 1), 2)))
            : $stepSec;
        $step = max(0.15, min(0.40, $effectiveStep));
        $offsets = [];
        for ($i = 0; $i < $n; $i++) {
            $offsets[] = round($i * $step, 2);
        }
        return $offsets;
    }

    /**
     * Build 5 to 7 staggered-peak feathered wave frames [W1..Wk] so every subject hits peak expression
     * at its own staggered timestamp while headwear, clothes & background stay locked (SSIM >= 0.985).
     *
     * @param list<array{rect: array{x: int, y: int, w: int, h: int}, tile_a: string, tile_b?: ?string, face_box?: ?array{x: float, y: float, w: float, h: float}}> $faceTiles
     * @return list<string>
     */
    public static function buildStaggeredWaveFrames(string $baseJpeg, array $faceTiles): array
    {
        if ($baseJpeg === '' || empty($faceTiles)) {
            return [];
        }

        $tileCount = count($faceTiles);
        $slotCount = ($tileCount >= 6) ? min(7, $tileCount) : 5;
        $maxSlot = max(1, $slotCount - 1);

        /** @var list<string> $frames */
        $frames = [];
        for ($slot = 0; $slot < $slotCount; $slot++) {
            /** @var list<array{rect: array{x: int, y: int, w: int, h: int}, jpeg: string, opacity: float, face_box?: array{x: float, y: float, w: float, h: float}|null}> $overlays */
            $overlays = [];
            foreach ($faceTiles as $idx => $tile) {
                $rect = $tile['rect'];
                $tileA = $tile['tile_a'];
                $tileB = $tile['tile_b'] ?? null;
                $faceBox = $tile['face_box'] ?? null;

                $peakPos = ($tileCount <= 1) ? ($maxSlot * 0.5) : ($maxSlot * ($idx / ($tileCount - 1)));
                $peakInt = (int)round($peakPos);
                $dist = (float)$slot - $peakPos;
                $opacity = ($slot === $peakInt)
                    ? 1.0
                    : round(max(0.20, exp(-0.5 * pow($dist / 0.85, 2))), 3);

                $useTile = ($slot > $peakInt && is_string($tileB) && $tileB !== '') ? $tileB : $tileA;
                $overlays[] = [
                    'rect'     => $rect,
                    'jpeg'     => $useTile,
                    'opacity'  => $opacity,
                    'face_box' => $faceBox,
                ];
            }

            $comp = self::compositeFeatheredFaces($baseJpeg, $overlays);
            if ($comp !== null && $comp !== '') {
                $frames[] = $comp;
            }
        }

        return $frames;
    }

    /**
     * Synthesise preset-tuned inner-ellipse facial animation while keeping headwear & shoulders locked.
     *
     * @param array{x: float, y: float, w: float, h: float}|null $tileFaceBox
     */
    public static function synthesiseGroupPresetTile(
        string $baseCropJpeg,
        ?array $tileFaceBox,
        string $preset,
        int $faceIndex,
        int $totalFaces
    ): string {
        $dir = ($faceIndex % 2 === 0) ? 1.0 : -1.0;
        [$intensity, $tilt] = match ($preset) {
            'group_joyful_laugh'  => [1.16, $dir * 0.70],
            'group_loving_gaze'   => [0.88, $dir * 0.25],
            'group_lean_celebrate' => [1.10, ($faceIndex < ($totalFaces * 0.5)) ? 0.90 : -0.90],
            default               => [1.00, $dir * 0.50],
        };

        return parent::synthesiseWarmSmileTile($baseCropJpeg, $tileFaceBox, $intensity, $tilt);
    }
}
