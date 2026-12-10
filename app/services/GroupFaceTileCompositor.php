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

    /**
     * Synthesise an expressive $0.00 in-house portrait tile supporting mouth opening,
     * lip rounding (speech visemes), upper-eyelid blinks, warm smiles, brow lift, and C1 head micro-tilt/nod.
     * Outer tile margins stay 100% locked at zero warp so clothing/headwear/background never smear.
     *
     * @param array{x: float, y: float, w: float, h: float}|null $tileFaceBox
     * @param array{
     *     smile?: float,
     *     mouth_open?: float,
     *     mouth_round?: float,
     *     blink?: float,
     *     brow_lift?: float,
     *     tilt_deg?: float,
     *     nod_px?: float
     * } $params
     */
    public static function synthesiseExpressivePortraitTile(
        string $baseCropJpeg,
        ?array $tileFaceBox = null,
        array $params = []
    ): string {
        if ($baseCropJpeg === '') {
            return $baseCropJpeg;
        }
        $src = @imagecreatefromstring($baseCropJpeg);
        if (!$src instanceof \GdImage) {
            return $baseCropJpeg;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 32 || $h < 32) {
            imagedestroy($src);
            return $baseCropJpeg;
        }

        $dst = imagecreatetruecolor($w, $h);
        if (!$dst instanceof \GdImage) {
            imagedestroy($src);
            return $baseCropJpeg;
        }
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);

        $fx = $tileFaceBox['x'] ?? 0.22;
        $fy = $tileFaceBox['y'] ?? 0.20;
        $fw = $tileFaceBox['w'] ?? 0.56;
        $fh = $tileFaceBox['h'] ?? 0.56;

        $fbX = $fx * $w;
        $fbY = $fy * $h;
        $fbW = max(24.0, $fw * $w);
        $fbH = max(24.0, $fh * $h);

        // Anchor anatomical landmarks inside BlazeFace/MediaPipe face box
        $fcx = $fbX + ($fbW * 0.50);
        $fcy = $fbY + ($fbH * 0.52);
        $rx = max(16.0, $fbW * 0.62);
        $ry = max(16.0, $fbH * 0.64);
        $invRx = 1.0 / $rx;
        $invRy = 1.0 / $ry;

        $mouthCx = $fbX + ($fbW * 0.50);
        $mouthCy = $fbY + ($fbH * 0.76);
        $eyeY = $fbY + ($fbH * 0.31);
        $leftEyeX = $fbX + ($fbW * 0.31);
        $rightEyeX = $fbX + ($fbW * 0.69);

        // Snap mouth anchor toward strongest horizontal lip-crease within lower mouth band
        $detectedMouth = self::detectLocalLipCrease($src, $w, $h, $fbX, $fbY, $fbW, $fbH);
        if ($detectedMouth !== null) {
            $mouthCx = ($mouthCx * 0.25) + ($detectedMouth[0] * 0.75);
            $mouthCy = ($mouthCy * 0.20) + ($detectedMouth[1] * 0.80);
        }

        $smile = max(0.0, min(1.5, (float)($params['smile'] ?? 0.0)));
        $mouthOpen = max(0.0, min(1.0, (float)($params['mouth_open'] ?? 0.0)));
        $mouthRound = max(0.0, min(1.0, (float)($params['mouth_round'] ?? 0.0)));
        $blink = max(0.0, min(1.0, (float)($params['blink'] ?? 0.0)));
        $browLift = max(0.0, min(1.0, (float)($params['brow_lift'] ?? 0.0)));
        $tiltDeg = max(-4.0, min(4.0, (float)($params['tilt_deg'] ?? 0.0)));
        $nodPx = max(-8.0, min(8.0, (float)($params['nod_px'] ?? 0.0)));

        $tiltRad = deg2rad($tiltDeg);
        $cosT = cos($tiltRad);
        $sinT = sin($tiltRad);

        $jawDropPx = $fbH * 0.095 * $mouthOpen;
        $upperLipLiftPx = $fbH * 0.026 * $mouthOpen;
        $smileLiftPx = $fbH * 0.042 * $smile;
        $smileSpreadPx = $fbW * 0.024 * $smile;
        $cheekLiftPx = 0.0;
        $mouthPinchPx = $fbW * 0.036 * $mouthRound;
        $browShiftPx = $fbH * 0.014 * $browLift;
        $blinkDropPx = $fbH * 0.022 * $blink;
        $blinkLowerLiftPx = $fbH * 0.008 * $blink;

        $eyeHalfW = max(5.0, $fbW * 0.085);
        $eyeHalfH = max(3.0, $fbH * 0.030);

        $yMin = max(1, (int)floor($fcy - $ry));
        $yMax = min($h - 2, (int)ceil($fcy + $ry));
        $xMin = max(1, (int)floor($fcx - $rx));
        $xMax = min($w - 2, (int)ceil($fcx + $rx));

        // Guard plane: prevent mouth/jaw warps from pulling pixels above nostrils/lower glasses rim
        $mouthUpperGuardY = $mouthCy - ($fbH * 0.14);

        for ($py = $yMin; $py <= $yMax; $py++) {
            $ny = ($py - $fcy) * $invRy;
            $ny2 = $ny * $ny;
            if ($ny2 >= 1.0) {
                continue;
            }

            $mouthGuard = ($py <= $mouthUpperGuardY)
                ? exp(-((($mouthUpperGuardY - $py) / max(4.0, $fbH * 0.035)) ** 2))
                : 1.0;

            $dyMouthNorm = ($py - $mouthCy) / max(6.0, $fbH * 0.095);
            $dyJawNorm = ($py - ($mouthCy + ($fbH * 0.085))) / max(8.0, $fbH * 0.14);
            $dyUpperLipNorm = ($py - ($mouthCy - ($fbH * 0.02))) / max(4.0, $fbH * 0.055);
            $dyCheekNorm = ($py - ($mouthCy - ($fbH * 0.04))) / max(7.0, $fbH * 0.10);
            $dyBrowNorm = ($py - ($fbY + ($fbH * 0.15))) / max(4.0, $fbH * 0.06);
            $dyUpperLidNorm = ($py - ($eyeY - ($fbH * 0.008))) / max(3.0, $fbH * 0.024);
            $dyLowerLidNorm = ($py - ($eyeY + ($fbH * 0.018))) / max(3.0, $fbH * 0.022);

            for ($px = $xMin; $px <= $xMax; $px++) {
                $nx = ($px - $fcx) * $invRx;
                $r2 = ($nx * $nx) + $ny2;
                if ($r2 >= 1.0) {
                    continue;
                }

                // Smooth C1 outer mask (100% locked at ellipse boundary r2 = 1.0)
                $env = 1.0 - $r2;
                $envSmooth = $env * $env;

                $dxMouthNorm = ($px - $mouthCx) / max(8.0, $fbW * 0.20);
                $dxLm = ($px - ($mouthCx - ($fbW * 0.18))) / max(5.0, $fbW * 0.105);
                $dxRm = ($px - ($mouthCx + ($fbW * 0.18))) / max(5.0, $fbW * 0.105);
                $wLm = exp(-($dxLm * $dxLm) - ($dyMouthNorm * $dyMouthNorm));
                $wRm = exp(-($dxRm * $dxRm) - ($dyMouthNorm * $dyMouthNorm));

                // 1. Jaw drop + upper-lip lift for open-mouth visemes (guarded below glasses/nostrils)
                $wJaw = exp(-(($dxMouthNorm * $dxMouthNorm) * 1.15) - ($dyJawNorm * $dyJawNorm)) * $mouthGuard;
                $wUpperLip = exp(-(($dxMouthNorm * $dxMouthNorm) * 1.6) - ($dyUpperLipNorm * $dyUpperLipNorm)) * $mouthGuard;

                // 2. Horizontal mouth-corner pinch for rounded vowels ("O/OO")
                $wRoundCorner = exp(-((abs($px - $mouthCx) - ($fbW * 0.15)) ** 2) / max(10.0, ($fbW * 0.10) ** 2))
                    * exp(-($dyMouthNorm * $dyMouthNorm)) * $mouthGuard;
                $pinchDir = ($px >= $mouthCx) ? 1.0 : -1.0;

                // 3. Lower-cheek glow weight, brow & tight inner-eyelid warps
                $dxLc = ($px - ($fbX + ($fbW * 0.26))) / max(7.0, $fbW * 0.14);
                $dxRc = ($px - ($fbX + ($fbW * 0.74))) / max(7.0, $fbW * 0.14);
                $wCheek = exp(-($dxLc * $dxLc) - ($dyCheekNorm * $dyCheekNorm))
                    + exp(-($dxRc * $dxRc) - ($dyCheekNorm * $dyCheekNorm));

                $dxLb = ($px - $leftEyeX) / max(4.0, $fbW * 0.08);
                $dxRb = ($px - $rightEyeX) / max(4.0, $fbW * 0.08);
                $wEyesHoriz = exp(-($dxLb * $dxLb)) + exp(-($dxRb * $dxRb));
                $wBrow = $wEyesHoriz * exp(-($dyBrowNorm * $dyBrowNorm));
                $wUpperLid = $wEyesHoriz * exp(-($dyUpperLidNorm * $dyUpperLidNorm));
                $wLowerLid = $wEyesHoriz * exp(-($dyLowerLidNorm * $dyLowerLidNorm));

                // Inverse-warp offset (source px = target px + warp)
                $dxWarp = (
                    (($wLm - $wRm) * $smileSpreadPx * $mouthGuard)
                    + ($pinchDir * $wRoundCorner * $mouthPinchPx)
                ) * $envSmooth;
                $dyWarp = (
                    (($wLm + $wRm) * $smileLiftPx * $mouthGuard)
                    + ($wCheek * $cheekLiftPx * $mouthGuard)
                    + ($wBrow * $browShiftPx)
                    + ($wUpperLip * $upperLipLiftPx)
                    + ($wLowerLid * $blinkLowerLiftPx)
                    - ($wJaw * $jawDropPx)
                    - ($wUpperLid * $blinkDropPx)
                ) * $envSmooth;

                // Rigid micro-tilt/nod disabled by default when tiltDeg/nodPx == 0 to protect glasses frames
                $rotDx = 0.0;
                $rotDy = 0.0;
                if (abs($tiltDeg) > 0.01 || abs($nodPx) > 0.01) {
                    $relX = $px - $fcx;
                    $relY = $py - $fcy;
                    $headWeight = $envSmooth * 0.65;
                    $rotDx = (($relX * ($cosT - 1.0)) - ($relY * $sinT)) * $headWeight;
                    $rotDy = (($relX * $sinT) + ($relY * ($cosT - 1.0)) - $nodPx) * $headWeight;
                }

                $sx = max(0.0, min((float)($w - 2), $px + $dxWarp + $rotDx));
                $sy = max(0.0, min((float)($h - 2), $py + $dyWarp + $rotDy));

                [$rVal, $gVal, $bVal] = self::sampleBilinearRgb($src, $sx, $sy);

                // Warm zygomatic cheek highlight on smile
                $photoEnv = max(0.0, 1.0 - ($r2 * $r2));
                if ($smile > 0.05) {
                    $rVal += $wCheek * $smile * $photoEnv * 11.5;
                    $gVal += $wCheek * $smile * $photoEnv * 9.5;
                    $bVal += $wCheek * $smile * $photoEnv * 7.0;
                }

                // Subtle lash-line fold darkening when eyelids close geometrically (multiplicative -> safe over glasses)
                if ($blink > 0.25) {
                    $eyeFold = 0.0;
                    foreach ([$leftEyeX, $rightEyeX] as $ex) {
                        $enx = ($px - $ex) / $eyeHalfW;
                        $eny = ($py - ($eyeY + ($fbH * 0.015))) / $eyeHalfH;
                        $eDist2 = ($enx * $enx) + ($eny * $eny);
                        if ($eDist2 < 1.0) {
                            $eyeFold = max($eyeFold, 1.0 - $eDist2);
                        }
                    }
                    if ($eyeFold > 0.0) {
                        $lidShade = 1.0 - ($eyeFold * 0.24 * $blink);
                        $rVal *= $lidShade;
                        $gVal *= $lidShade;
                        $bVal *= $lidShade;
                    }
                }

                $outR = (int)max(0, min(255, round($rVal)));
                $outG = (int)max(0, min(255, round($gVal)));
                $outB = (int)max(0, min(255, round($bVal)));
                imagesetpixel($dst, $px, $py, ($outR << 16) | ($outG << 8) | $outB);
            }
        }

        imagedestroy($src);
        ob_start();
        imagejpeg($dst, null, 94);
        $outJpeg = (string)ob_get_clean();
        imagedestroy($dst);

        return $outJpeg !== '' ? $outJpeg : $baseCropJpeg;
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private static function sampleBilinearRgb(\GdImage $src, float $sx, float $sy): array
    {
        $ix = (int)floor($sx);
        $iy = (int)floor($sy);
        $fxW = $sx - $ix;
        $fyW = $sy - $iy;
        $invFx = 1.0 - $fxW;
        $invFy = 1.0 - $fyW;

        $c00 = imagecolorat($src, $ix, $iy);
        $c10 = imagecolorat($src, $ix + 1, $iy);
        $c01 = imagecolorat($src, $ix, $iy + 1);
        $c11 = imagecolorat($src, $ix + 1, $iy + 1);

        $w00 = $invFx * $invFy;
        $w10 = $fxW * $invFy;
        $w01 = $invFx * $fyW;
        $w11 = $fxW * $fyW;

        $r = ($c00 !== false ? (($c00 >> 16) & 0xFF) * $w00 : 0.0)
            + ($c10 !== false ? (($c10 >> 16) & 0xFF) * $w10 : 0.0)
            + ($c01 !== false ? (($c01 >> 16) & 0xFF) * $w01 : 0.0)
            + ($c11 !== false ? (($c11 >> 16) & 0xFF) * $w11 : 0.0);
        $g = ($c00 !== false ? (($c00 >> 8) & 0xFF) * $w00 : 0.0)
            + ($c10 !== false ? (($c10 >> 8) & 0xFF) * $w10 : 0.0)
            + ($c01 !== false ? (($c01 >> 8) & 0xFF) * $w01 : 0.0)
            + ($c11 !== false ? (($c11 >> 8) & 0xFF) * $w11 : 0.0);
        $b = ($c00 !== false ? ($c00 & 0xFF) * $w00 : 0.0)
            + ($c10 !== false ? ($c10 & 0xFF) * $w10 : 0.0)
            + ($c01 !== false ? ($c01 & 0xFF) * $w01 : 0.0)
            + ($c11 !== false ? ($c11 & 0xFF) * $w11 : 0.0);

        return [$r, $g, $b];
    }

    /**
     * Find strongest horizontal lip-slit contrast inside lower face ROI so mouth warps
     * align on both frontal and 3/4 poses without ever hitting cheek skin.
     *
     * @return array{0: float, 1: float}|null
     */
    private static function detectLocalLipCrease(\GdImage $src, int $w, int $h, float $fbX, float $fbY, float $fbW, float $fbH): ?array
    {
        $x0 = max(2, (int)floor($fbX + ($fbW * 0.26)));
        $x1 = min($w - 3, (int)ceil($fbX + ($fbW * 0.84)));
        $y0 = max(4, (int)floor($fbY + ($fbH * 0.70)));
        $y1 = min($h - 5, (int)ceil($fbY + ($fbH * 0.88)));
        if ($x1 <= $x0 || $y1 <= $y0) {
            return null;
        }

        $bestScore = -1.0;
        $bestX = 0.0;
        $bestY = 0.0;
        $stepY = max(1, (int)floor(($y1 - $y0) / 30));
        $stepX = max(1, (int)floor(($x1 - $x0) / 30));

        for ($py = $y0; $py <= $y1; $py += $stepY) {
            for ($px = $x0; $px <= $x1; $px += $stepX) {
                $cU = imagecolorat($src, $px, $py - 3);
                $cC = imagecolorat($src, $px, $py);
                $cD = imagecolorat($src, $px, $py + 3);
                if ($cU === false || $cC === false || $cD === false) {
                    continue;
                }
                $yU = 0.299 * (($cU >> 16) & 0xFF) + 0.587 * (($cU >> 8) & 0xFF) + 0.114 * ($cU & 0xFF);
                $yC = 0.299 * (($cC >> 16) & 0xFF) + 0.587 * (($cC >> 8) & 0xFF) + 0.114 * ($cC & 0xFF);
                $yD = 0.299 * (($cD >> 16) & 0xFF) + 0.587 * (($cD >> 8) & 0xFF) + 0.114 * ($cD & 0xFF);
                if ($yU < 38.0 || $yD < 38.0) {
                    continue;
                }
                $score = ($yU - $yC) + ($yD - $yC);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestX = (float)$px;
                    $bestY = (float)$py;
                }
            }
        }

        return $bestScore >= 16.0 ? [$bestX, $bestY] : null;
    }
}
