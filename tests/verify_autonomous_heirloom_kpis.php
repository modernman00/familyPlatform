<?php

declare(strict_types=1);

/**
 * Autonomous 7-KPI Quantitative Verification Suite for Living Heirloom
 * (Track 1: Group Photo Per-Face Motion & Stability + Track 2: Heritage Photo Restore & Colourise).
 *
 * Strict verifier owned exclusively by @kpi-verifier.
 * Never mutates production code or production DB tables (uses isolated SQLite :memory: + temp cleanup).
 */

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

require_once __DIR__ . '/../app/config/_env.php';

use App\services\GroupFaceTileCompositor;
use App\services\HeritagePhotoRestoreService;
use App\services\LivingMotionVideoService;

/**
 * @phpstan-type FaceBox array{x: float, y: float, w: float, h: float}
 * @phpstan-type PixelRect array{x: int, y: int, w: int, h: int}
 * @phpstan-type KpiRow array{id: string, name: string, measured: string, target: string, passed: bool, details: list<string>}
 */
final class AutonomousHeirloomKpiHarness
{
    private const ROOT_DIR = __DIR__ . '/..';

    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * Build a minimal 67-byte valid PNG header declaring arbitrary dimensions without allocating pixel memory.
     */
    public static function makePngHeaderBomb(int $width, int $height): string
    {
        $signature = "\x89PNG\r\n\x1a\n";
        $ihdrData = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $ihdrChunk = pack('N', 13) . 'IHDR' . $ihdrData . pack('N', crc32('IHDR' . $ihdrData));
        $iendChunk = pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
        return $signature . $ihdrChunk . $iendChunk;
    }

    /**
     * Clamp an integer strictly into [0, 255] for GD imagecolorallocate().
     *
     * @return int<0, 255>
     */
    private static function clampByte(int $v): int
    {
        return max(0, min(255, $v));
    }

    /**
     * Render a realistic textured interior background so SSIM strictly detects any blurring, shift, or ghosting.
     */
    private static function paintRichTexturedBackdrop(GdImage $im, int $w, int $h, int $seed = 1): void
    {
        for ($y = 0; $y < $h; $y++) {
            $t = $y / max(1, $h - 1);
            $r = self::clampByte((int)round(58 + 26 * $t));
            $g = self::clampByte((int)round(64 + 22 * $t));
            $b = self::clampByte((int)round(74 + 18 * $t));
            $col = (int)imagecolorallocate($im, $r, $g, $b);
            imageline($im, 0, $y, $w - 1, $y, $col);
        }

        // Architectural wainscoting & wallpaper geometric texture
        $gridDark = (int)imagecolorallocate($im, 42, 48, 56);
        $gridLight = (int)imagecolorallocate($im, 98, 102, 108);
        $woodWarm = (int)imagecolorallocate($im, 104, 78, 56);
        $leafCol = (int)imagecolorallocate($im, 48, 92, 58);

        for ($x = 18; $x < $w; $x += 36) {
            imageline($im, $x, 0, $x, $h - 1, $gridDark);
            imageline($im, $x + 1, 0, $x + 1, $h - 1, $gridLight);
        }
        for ($y = 24; $y < $h; $y += 42) {
            imageline($im, 0, $y, $w - 1, $y, $gridDark);
        }

        // Framed picture & bookshelf props on outer edges
        imagerectangle($im, 14, 16, (int)round($w * 0.14), (int)round($h * 0.24), $woodWarm);
        imagerectangle($im, (int)round($w * 0.86), 16, $w - 14, (int)round($h * 0.24), $woodWarm);
        for ($i = 0; $i < 6; $i++) {
            $bx = 20 + ($i * 12) + ($seed * 3);
            if ($bx + 8 < (int)round($w * 0.14)) {
                imagefilledrectangle($im, $bx, 24, $bx + 7, (int)round($h * 0.22), $leafCol);
            }
        }
    }

    /**
     * Draw an anatomically structured portrait subject (shoulders, hair, oval shaded face, eyes, brows, nose, neutral mouth).
     *
     * @param FaceBox $box Normalized face bounding box
     * @param array{r: int, g: int, b: int} $skinRgb
     * @param array{r: int, g: int, b: int} $shirtRgb
     */
    private static function paintPortraitSubject(
        GdImage $im,
        int $imgW,
        int $imgH,
        array $box,
        array $skinRgb,
        array $shirtRgb
    ): void {
        $fx = (int)round($box['x'] * $imgW);
        $fy = (int)round($box['y'] * $imgH);
        $fw = (int)round($box['w'] * $imgW);
        $fh = (int)round($box['h'] * $imgH);
        $cx = $fx + (int)round($fw * 0.5);
        $cy = $fy + (int)round($fh * 0.5);

        $skinBase = (int)imagecolorallocate($im, self::clampByte($skinRgb['r']), self::clampByte($skinRgb['g']), self::clampByte($skinRgb['b']));
        $skinShadow = (int)imagecolorallocate(
            $im,
            self::clampByte(max(20, $skinRgb['r'] - 24)),
            self::clampByte(max(16, $skinRgb['g'] - 22)),
            self::clampByte(max(14, $skinRgb['b'] - 20))
        );
        $skinLight = (int)imagecolorallocate(
            $im,
            self::clampByte(min(245, $skinRgb['r'] + 18)),
            self::clampByte(min(240, $skinRgb['g'] + 14)),
            self::clampByte(min(235, $skinRgb['b'] + 12))
        );
        $hairCol = (int)imagecolorallocate($im, 34, 26, 22);
        $shirtCol = (int)imagecolorallocate($im, self::clampByte($shirtRgb['r']), self::clampByte($shirtRgb['g']), self::clampByte($shirtRgb['b']));
        $eyeWhite = (int)imagecolorallocate($im, 232, 228, 224);
        $irisCol = (int)imagecolorallocate($im, 32, 24, 18);
        $lipCol = (int)imagecolorallocate(
            $im,
            self::clampByte(max(35, $skinRgb['r'] - 34)),
            self::clampByte(max(22, $skinRgb['g'] - 42)),
            self::clampByte(max(22, $skinRgb['b'] - 38))
        );

        // Torso & shoulders
        imagefilledellipse(
            $im,
            $cx,
            $fy + (int)round($fh * 1.48),
            (int)round($fw * 2.15),
            (int)round($fh * 1.25),
            $shirtCol
        );
        // Neck
        imagefilledrectangle(
            $im,
            $cx - (int)round($fw * 0.22),
            $fy + (int)round($fh * 0.86),
            $cx + (int)round($fw * 0.22),
            $fy + (int)round($fh * 1.18),
            $skinShadow
        );
        // Hair crown behind head
        imagefilledellipse(
            $im,
            $cx,
            $cy - (int)round($fh * 0.14),
            (int)round($fw * 1.16),
            (int)round($fh * 1.08),
            $hairCol
        );
        // Ears
        imagefilledellipse($im, $fx + (int)round($fw * 0.04), $cy + (int)round($fh * 0.03), max(6, (int)round($fw * 0.14)), max(10, (int)round($fh * 0.24)), $skinShadow);
        imagefilledellipse($im, $fx + (int)round($fw * 0.96), $cy + (int)round($fh * 0.03), max(6, (int)round($fw * 0.14)), max(10, (int)round($fh * 0.24)), $skinShadow);

        // Main oval face + gentle 3D shading
        imagefilledellipse($im, $cx, $cy, (int)round($fw * 0.96), (int)round($fh * 0.98), $skinShadow);
        imagefilledellipse($im, $cx, $cy - (int)round($fh * 0.02), (int)round($fw * 0.88), (int)round($fh * 0.90), $skinBase);
        imagefilledellipse($im, $cx, $cy - (int)round($fh * 0.14), (int)round($fw * 0.62), (int)round($fh * 0.34), $skinLight);

        // Soft cheek highlights
        imagefilledellipse($im, $fx + (int)round($fw * 0.30), $fy + (int)round($fh * 0.56), (int)round($fw * 0.22), (int)round($fh * 0.16), $skinLight);
        imagefilledellipse($im, $fx + (int)round($fw * 0.70), $fy + (int)round($fh * 0.56), (int)round($fw * 0.22), (int)round($fh * 0.16), $skinLight);

        // Eyebrows
        $browY = $fy + (int)round($fh * 0.30);
        $browThick = max(2, (int)round($fh * 0.03));
        imagefilledrectangle($im, $fx + (int)round($fw * 0.22), $browY, $fx + (int)round($fw * 0.43), $browY + $browThick, $hairCol);
        imagefilledrectangle($im, $fx + (int)round($fw * 0.57), $browY, $fx + (int)round($fw * 0.78), $browY + $browThick, $hairCol);

        // Eyes (sclera + iris)
        $eyeY = $fy + (int)round($fh * 0.40);
        $eyeW = max(8, (int)round($fw * 0.18));
        $eyeH = max(5, (int)round($fh * 0.08));
        $irisR = max(4, (int)round($eyeH * 0.85));
        imagefilledellipse($im, $fx + (int)round($fw * 0.33), $eyeY, $eyeW, $eyeH, $eyeWhite);
        imagefilledellipse($im, $fx + (int)round($fw * 0.67), $eyeY, $eyeW, $eyeH, $eyeWhite);
        imagefilledellipse($im, $fx + (int)round($fw * 0.33), $eyeY, $irisR, $irisR, $irisCol);
        imagefilledellipse($im, $fx + (int)round($fw * 0.67), $eyeY, $irisR, $irisR, $irisCol);

        // Nose bridge + nostrils
        imagefilledrectangle($im, $cx - max(2, (int)round($fw * 0.03)), $fy + (int)round($fh * 0.44), $cx + max(2, (int)round($fw * 0.03)), $fy + (int)round($fh * 0.62), $skinLight);
        imagefilledellipse($im, $cx, $fy + (int)round($fh * 0.63), max(8, (int)round($fw * 0.16)), max(4, (int)round($fh * 0.06)), $skinShadow);

        // Neutral closed mouth (gives clear baseline before warm smile lift)
        $mouthY = $fy + (int)round($fh * 0.76);
        $mouthW = max(14, (int)round($fw * 0.34));
        $mouthH = max(4, (int)round($fh * 0.06));
        imagefilledellipse($im, $cx, $mouthY, $mouthW, $mouthH, $lipCol);
        imageline($im, $cx - (int)round($mouthW * 0.45), $mouthY, $cx + (int)round($mouthW * 0.45), $mouthY, $hairCol);
    }

    /**
     * Fixture A: 3-person family group photo (768x432 JPEG).
     *
     * @return array{jpeg: string, width: int, height: int, face_boxes: list<FaceBox>}
     */
    public function buildThreePersonGroupFixture(): array
    {
        $w = 768;
        $h = 432;
        $im = imagecreatetruecolor($w, $h);
        if (!$im instanceof GdImage) {
            throw new RuntimeException('Failed to allocate 3-person fixture image');
        }
        self::paintRichTexturedBackdrop($im, $w, $h, 1);

        /** @var list<FaceBox> $boxes */
        $boxes = [
            ['x' => 0.10, 'y' => 0.22, 'w' => 0.16, 'h' => 0.31],
            ['x' => 0.42, 'y' => 0.19, 'w' => 0.16, 'h' => 0.31],
            ['x' => 0.74, 'y' => 0.23, 'w' => 0.16, 'h' => 0.31],
        ];
        $skins = [
            ['r' => 148, 'g' => 98, 'b' => 68],
            ['r' => 176, 'g' => 122, 'b' => 88],
            ['r' => 126, 'g' => 82, 'b' => 56],
        ];
        $shirts = [
            ['r' => 38, 'g' => 76, 'b' => 124],
            ['r' => 142, 'g' => 52, 'b' => 64],
            ['r' => 42, 'g' => 104, 'b' => 78],
        ];

        foreach ($boxes as $idx => $box) {
            self::paintPortraitSubject($im, $w, $h, $box, $skins[$idx], $shirts[$idx]);
        }

        ob_start();
        imagejpeg($im, null, 95);
        $jpeg = (string)ob_get_clean();
        imagedestroy($im);

        return ['jpeg' => $jpeg, 'width' => $w, 'height' => $h, 'face_boxes' => $boxes];
    }

    /**
     * Fixture B: Close-up 2-person couple portrait (512x576 JPEG) with overlapping padded crop rects.
     *
     * @return array{jpeg: string, width: int, height: int, face_boxes: list<FaceBox>}
     */
    public function buildCloseUpCoupleFixture(): array
    {
        $w = 512;
        $h = 576;
        $im = imagecreatetruecolor($w, $h);
        if (!$im instanceof GdImage) {
            throw new RuntimeException('Failed to allocate couple fixture image');
        }
        self::paintRichTexturedBackdrop($im, $w, $h, 2);

        /** @var list<FaceBox> $boxes */
        $boxes = [
            ['x' => 0.14, 'y' => 0.28, 'w' => 0.30, 'h' => 0.27],
            ['x' => 0.54, 'y' => 0.26, 'w' => 0.31, 'h' => 0.28],
        ];
        self::paintPortraitSubject($im, $w, $h, $boxes[0], ['r' => 152, 'g' => 102, 'b' => 72], ['r' => 52, 'g' => 68, 'b' => 112]);
        self::paintPortraitSubject($im, $w, $h, $boxes[1], ['r' => 172, 'g' => 118, 'b' => 84], ['r' => 128, 'g' => 58, 'b' => 76]);

        ob_start();
        imagejpeg($im, null, 95);
        $jpeg = (string)ob_get_clean();
        imagedestroy($im);

        return ['jpeg' => $jpeg, 'width' => $w, 'height' => $h, 'face_boxes' => $boxes];
    }

    /**
     * Fixture C: Clean Reference Portrait + Synthetically Scratched & Stained Heritage Portrait (512x576 PNG).
     *
     * @return array{
     *     clean_png: string,
     *     damaged_png: string,
     *     width: int,
     *     height: int,
     *     face_box: FaceBox,
     *     landmark_roi: PixelRect,
     *     anomaly_coords: list<array{x: int, y: int}>,
     *     anomaly_lookup: array<string, true>
     * }
     */
    public function buildScratchedAndStainedFixtures(): array
    {
        $w = 512;
        $h = 576;
        $faceBox = ['x' => 0.28, 'y' => 0.18, 'w' => 0.44, 'h' => 0.44];

        $clean = imagecreatetruecolor($w, $h);
        if (!$clean instanceof GdImage) {
            throw new RuntimeException('Failed to allocate clean reference portrait');
        }
        self::paintRichTexturedBackdrop($clean, $w, $h, 3);
        self::paintPortraitSubject($clean, $w, $h, $faceBox, ['r' => 164, 'g' => 114, 'b' => 82], ['r' => 68, 'g' => 54, 'b' => 44]);

        ob_start();
        imagepng($clean);
        $cleanPng = (string)ob_get_clean();

        // Clone clean image and overlay known white scratch lines + dark water stain blotches
        $damaged = imagecreatefromstring($cleanPng);
        if (!$damaged instanceof GdImage) {
            imagedestroy($clean);
            throw new RuntimeException('Failed to clone clean reference portrait');
        }

        $whiteScratch = (int)imagecolorallocate($damaged, 252, 250, 248);
        $brightSpeck = (int)imagecolorallocate($damaged, 250, 248, 244);
        $darkStain = (int)imagecolorallocate($damaged, 18, 12, 8);

        // 4 crisp white scratch lines (1-2px width) crossing backdrop, cheek, forehead, and shoulder
        imagesetthickness($damaged, 2);
        imageline($damaged, 68, 44, 178, 392, $whiteScratch);
        imageline($damaged, 336, 52, 434, 418, $whiteScratch);
        imageline($damaged, 186, 128, 324, 146, $whiteScratch);
        imageline($damaged, 124, 440, 386, 466, $whiteScratch);
        imagesetthickness($damaged, 1);

        // Scattered dust speckles
        $specks = [
            [92, 160], [118, 224], [398, 178], [422, 260],
            [212, 174], [298, 286], [160, 340], [356, 332],
        ];
        foreach ($specks as [$sx, $sy]) {
            imagefilledellipse($damaged, $sx, $sy, 4, 4, $brightSpeck);
        }

        // 2 dark stain blotches (water/ink spots) on outer backdrop & lower cheek/collar
        imagefilledellipse($damaged, 102, 312, 22, 18, $darkStain);
        imagefilledellipse($damaged, 404, 304, 24, 18, $darkStain);

        // Record exact anomaly pixel coordinates where |Y_damaged - Y_clean| >= 22
        /** @var list<array{x: int, y: int}> $anomalyCoords */
        $anomalyCoords = [];
        /** @var array<string, true> $anomalyLookup */
        $anomalyLookup = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $yc = self::pixelLuma($clean, $x, $y);
                $yd = self::pixelLuma($damaged, $x, $y);
                if (abs($yd - $yc) >= 22.0) {
                    $anomalyCoords[] = ['x' => $x, 'y' => $y];
                    $anomalyLookup[$x . ',' . $y] = true;
                }
            }
        }

        ob_start();
        imagepng($damaged);
        $damagedPng = (string)ob_get_clean();

        imagedestroy($clean);
        imagedestroy($damaged);

        $landmarkRoi = [
            'x' => (int)round(($faceBox['x'] + 0.14 * $faceBox['w']) * $w),
            'y' => (int)round(($faceBox['y'] + 0.24 * $faceBox['h']) * $h),
            'w' => (int)round(0.72 * $faceBox['w'] * $w),
            'h' => (int)round(0.60 * $faceBox['h'] * $h),
        ];

        return [
            'clean_png'      => $cleanPng,
            'damaged_png'    => $damagedPng,
            'width'          => $w,
            'height'         => $h,
            'face_box'       => $faceBox,
            'landmark_roi'   => $landmarkRoi,
            'anomaly_coords' => $anomalyCoords,
            'anomaly_lookup' => $anomalyLookup,
        ];
    }

    /**
     * Fixture D: Pure Rec.709 Monochrome B&W Portrait (S < 0.01) with known skin ROI.
     *
     * @return array{bw_png: string, width: int, height: int, face_box: FaceBox, skin_roi: PixelRect}
     */
    public function buildBwPortraitFixture(): array
    {
        $w = 512;
        $h = 576;
        $faceBox = ['x' => 0.28, 'y' => 0.18, 'w' => 0.44, 'h' => 0.44];

        $im = imagecreatetruecolor($w, $h);
        if (!$im instanceof GdImage) {
            throw new RuntimeException('Failed to allocate B&W fixture portrait');
        }
        self::paintRichTexturedBackdrop($im, $w, $h, 4);
        self::paintPortraitSubject($im, $w, $h, $faceBox, ['r' => 162, 'g' => 112, 'b' => 80], ['r' => 54, 'g' => 72, 'b' => 98]);

        // Convert strictly to Rec.709 neutral grayscale (R === G === B -> S === 0.0)
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $yVal = (int)round(self::pixelLuma($im, $x, $y));
                $yVal = max(0, min(255, $yVal));
                $gray = ($yVal << 16) | ($yVal << 8) | $yVal;
                imagesetpixel($im, $x, $y, $gray);
            }
        }

        ob_start();
        imagepng($im);
        $bwPng = (string)ob_get_clean();
        imagedestroy($im);

        // Cheek/forehead skin ROI inside face box (avoids dark eyes/brows)
        $skinRoi = [
            'x' => (int)round(($faceBox['x'] + 0.18 * $faceBox['w']) * $w),
            'y' => (int)round(($faceBox['y'] + 0.46 * $faceBox['h']) * $h),
            'w' => (int)round(0.64 * $faceBox['w'] * $w),
            'h' => (int)round(0.24 * $faceBox['h'] * $h),
        ];

        return [
            'bw_png'   => $bwPng,
            'width'    => $w,
            'height'   => $h,
            'face_box' => $faceBox,
            'skin_roi' => $skinRoi,
        ];
    }

    /**
     * Rec.709 luminance Y in [0.0, 255.0].
     */
    public static function pixelLuma(GdImage $im, int $x, int $y): float
    {
        $rgb = (int)imagecolorat($im, $x, $y);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;
        return (0.2126 * $r) + (0.7152 * $g) + (0.0722 * $b);
    }

    /**
     * Exact RGB -> HSV conversion (H in [0, 360), S in [0, 1], V in [0, 1]).
     *
     * @return array{h: float, s: float, v: float}
     */
    public static function rgbToHsv(int $r, int $g, int $b): array
    {
        $rf = $r / 255.0;
        $gf = $g / 255.0;
        $bf = $b / 255.0;
        $max = max($rf, $gf, $bf);
        $min = min($rf, $gf, $bf);
        $delta = $max - $min;

        $h = 0.0;
        if ($delta > 1e-6) {
            if ($max === $rf) {
                $h = 60.0 * fmod((($gf - $bf) / $delta), 6.0);
            } elseif ($max === $gf) {
                $h = 60.0 * ((($bf - $rf) / $delta) + 2.0);
            } else {
                $h = 60.0 * ((($rf - $gf) / $delta) + 4.0);
            }
            if ($h < 0.0) {
                $h += 360.0;
            }
        }
        $s = $max > 1e-6 ? ($delta / $max) : 0.0;
        return ['h' => $h, 's' => $s, 'v' => $max];
    }

    /**
     * Mean pixel luminance delta ΔY (0..255) inside a pixel ROI between two identically sized images.
     *
     * @param PixelRect $roi
     */
    public static function computeMeanLuminanceDelta(GdImage $base, GdImage $frame, array $roi): float
    {
        $w = min(imagesx($base), imagesx($frame));
        $h = min(imagesy($base), imagesy($frame));
        $x0 = max(0, min($w - 1, $roi['x']));
        $y0 = max(0, min($h - 1, $roi['y']));
        $x1 = max($x0 + 1, min($w, $roi['x'] + $roi['w']));
        $y1 = max($y0 + 1, min($h, $roi['y'] + $roi['h']));

        $sum = 0.0;
        $count = 0;
        for ($y = $y0; $y < $y1; $y++) {
            for ($x = $x0; $x < $x1; $x++) {
                $sum += abs(self::pixelLuma($frame, $x, $y) - self::pixelLuma($base, $x, $y));
                $count++;
            }
        }
        return $count > 0 ? ($sum / $count) : 0.0;
    }

    /**
     * Exact Wang et al. (2004) windowed 8x8 luminance SSIM over an arbitrary rectangular ROI,
     * optionally skipping pixels in $excludeLookup ("x,y" => true).
     *
     * @param PixelRect $roi
     * @param array<string, true>|null $excludeLookup
     */
    public static function computeWindowedSsim(
        GdImage $imgA,
        GdImage $imgB,
        array $roi,
        ?array $excludeLookup = null,
        int $win = 8,
        int $stride = 4
    ): float {
        $c1 = 6.5025;   // (0.01 * 255)^2
        $c2 = 58.5225;  // (0.03 * 255)^2

        $w = min(imagesx($imgA), imagesx($imgB));
        $h = min(imagesy($imgA), imagesy($imgB));
        $x0 = max(0, min($w - $win, $roi['x']));
        $y0 = max(0, min($h - $win, $roi['y']));
        $x1 = max($x0 + $win, min($w, $roi['x'] + $roi['w']));
        $y1 = max($y0 + $win, min($h, $roi['y'] + $roi['h']));

        $ssimSum = 0.0;
        $winCount = 0;

        for ($wy = $y0; $wy <= $y1 - $win; $wy += $stride) {
            for ($wx = $x0; $wx <= $x1 - $win; $wx += $stride) {
                $n = 0;
                $sumA = 0.0;
                $sumB = 0.0;
                /** @var list<float> $valsA */
                $valsA = [];
                /** @var list<float> $valsB */
                $valsB = [];

                for ($dy = 0; $dy < $win; $dy++) {
                    for ($dx = 0; $dx < $win; $dx++) {
                        $px = $wx + $dx;
                        $py = $wy + $dy;
                        if ($excludeLookup !== null && isset($excludeLookup[$px . ',' . $py])) {
                            continue;
                        }
                        $la = self::pixelLuma($imgA, $px, $py);
                        $lb = self::pixelLuma($imgB, $px, $py);
                        $valsA[] = $la;
                        $valsB[] = $lb;
                        $sumA += $la;
                        $sumB += $lb;
                        $n++;
                    }
                }
                if ($n < 16) {
                    continue;
                }
                $muA = $sumA / $n;
                $muB = $sumB / $n;
                $varA = 0.0;
                $varB = 0.0;
                $cov = 0.0;
                for ($i = 0; $i < $n; $i++) {
                    $da = $valsA[$i] - $muA;
                    $db = $valsB[$i] - $muB;
                    $varA += $da * $da;
                    $varB += $db * $db;
                    $cov += $da * $db;
                }
                $denomN = max(1, $n - 1);
                $varA /= $denomN;
                $varB /= $denomN;
                $cov /= $denomN;

                $num = (2.0 * $muA * $muB + $c1) * (2.0 * $cov + $c2);
                $den = ($muA * $muA + $muB * $muB + $c1) * ($varA + $varB + $c2);
                $ssimSum += ($den > 1e-12) ? ($num / $den) : 1.0;
                $winCount++;
            }
        }

        return $winCount > 0 ? ($ssimSum / $winCount) : 0.0;
    }

    /**
     * Exact luminance SSIM strictly outside every face's padded feathered ellipse mask.
     *
     * @param list<FaceBox> $faceBoxes
     */
    public static function computeNonFaceBackgroundSsim(GdImage $base, GdImage $frame, array $faceBoxes): float
    {
        $w = min(imagesx($base), imagesx($frame));
        $h = min(imagesy($base), imagesy($frame));

        // Build exclude lookup for all pixels inside each padded face crop ellipse (radius 1.70x box)
        /** @var array<string, true> $faceExclude */
        $faceExclude = [];
        foreach ($faceBoxes as $box) {
            $cx = ($box['x'] + $box['w'] * 0.5) * $w;
            $cy = ($box['y'] + $box['h'] * 0.5) * $h;
            $rx = max(12.0, $box['w'] * $w * 0.85);
            $ry = max(12.0, $box['h'] * $h * 0.88);
            $xMin = max(0, (int)floor($cx - $rx));
            $xMax = min($w - 1, (int)ceil($cx + $rx));
            $yMin = max(0, (int)floor($cy - $ry));
            $yMax = min($h - 1, (int)ceil($cy + $ry));
            for ($y = $yMin; $y <= $yMax; $y++) {
                $ny = ($y - $cy) / $ry;
                $ny2 = $ny * $ny;
                if ($ny2 > 1.0) {
                    continue;
                }
                for ($x = $xMin; $x <= $xMax; $x++) {
                    $nx = ($x - $cx) / $rx;
                    if (($nx * $nx) + $ny2 <= 1.0) {
                        $faceExclude[$x . ',' . $y] = true;
                    }
                }
            }
        }

        return self::computeWindowedSsim(
            $base,
            $frame,
            ['x' => 0, 'y' => 0, 'w' => $w, 'h' => $h],
            $faceExclude,
            8,
            6
        );
    }

    /**
     * Blend two images 50/50 (simulates mid-crossfade frame between two keyframes prior to zoompan).
     */
    public static function blendMidCrossfade(GdImage $a, GdImage $b): GdImage
    {
        $w = min(imagesx($a), imagesx($b));
        $h = min(imagesy($a), imagesy($b));
        $out = imagecreatetruecolor($w, $h);
        if (!$out instanceof GdImage) {
            throw new RuntimeException('Failed to allocate mid-crossfade buffer');
        }
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgbA = (int)imagecolorat($a, $x, $y);
                $rgbB = (int)imagecolorat($b, $x, $y);
                $r = (((($rgbA >> 16) & 0xFF) + (($rgbB >> 16) & 0xFF)) >> 1);
                $g = (((($rgbA >> 8) & 0xFF) + (($rgbB >> 8) & 0xFF)) >> 1);
                $bl = ((($rgbA & 0xFF) + ($rgbB & 0xFF)) >> 1);
                imagesetpixel($out, $x, $y, ($r << 16) | ($g << 8) | $bl);
            }
        }
        return $out;
    }

    /**
     * Measure head/face centroid shift as % of face width using both:
     *  (1) Luminance-weighted face centroid shift
     *  (2) 2D Normalized Cross-Correlation (NCC) rigid shift on the upper-face/eye-brow anchor
     *
     * @param FaceBox $box
     * @return array{centroid_shift_pct: float, ncc_shift_pct: float, max_shift_pct: float}
     */
    public static function computeFaceCentroidShiftPct(GdImage $base, GdImage $frame, array $box): array
    {
        $w = min(imagesx($base), imagesx($frame));
        $h = min(imagesy($base), imagesy($frame));
        $fx = max(0, (int)round($box['x'] * $w));
        $fy = max(0, (int)round($box['y'] * $h));
        $fw = max(12, min($w - $fx, (int)round($box['w'] * $w)));
        $fh = max(12, min($h - $fy, (int)round($box['h'] * $h)));

        // 1. Luminance-weighted centroid inside face box
        $sumW0 = 0.0;
        $cx0 = 0.0;
        $cy0 = 0.0;
        $sumW1 = 0.0;
        $cx1 = 0.0;
        $cy1 = 0.0;
        for ($y = $fy; $y < $fy + $fh; $y++) {
            for ($x = $fx; $x < $fx + $fw; $x++) {
                $l0 = self::pixelLuma($base, $x, $y);
                $l1 = self::pixelLuma($frame, $x, $y);
                $sumW0 += $l0;
                $cx0 += $x * $l0;
                $cy0 += $y * $l0;
                $sumW1 += $l1;
                $cx1 += $x * $l1;
                $cy1 += $y * $l1;
            }
        }
        $dxC = ($sumW0 > 1e-6 && $sumW1 > 1e-6) ? (($cx1 / $sumW1) - ($cx0 / $sumW0)) : 0.0;
        $dyC = ($sumW0 > 1e-6 && $sumW1 > 1e-6) ? (($cy1 / $sumW1) - ($cy0 / $sumW0)) : 0.0;
        $centroidShiftPct = (hypot($dxC, $dyC) / $fw) * 100.0;

        // 2. 2D NCC rigid shift search on upper-face anchor (eyes/brows/nose bridge: y in [0.22..0.56])
        $ax = $fx + (int)round($fw * 0.15);
        $ay = $fy + (int)round($fh * 0.22);
        $aw = max(8, (int)round($fw * 0.70));
        $ah = max(8, (int)round($fh * 0.36));
        $maxDisp = max(4, (int)round($fw * 0.12));

        $bestScore = -2.0;
        $bestDx = 0;
        $bestDy = 0;

        // Pre-sample base template on 2px stride
        /** @var list<array{dx: int, dy: int, l: float}> $tpl */
        $tpl = [];
        $tplSum = 0.0;
        for ($ty = 0; $ty < $ah; $ty += 2) {
            for ($tx = 0; $tx < $aw; $tx += 2) {
                $px = $ax + $tx;
                $py = $ay + $ty;
                if ($px >= 0 && $px < $w && $py >= 0 && $py < $h) {
                    $lv = self::pixelLuma($base, $px, $py);
                    $tpl[] = ['dx' => $tx, 'dy' => $ty, 'l' => $lv];
                    $tplSum += $lv;
                }
            }
        }
        $tplN = count($tpl);
        if ($tplN > 4) {
            $tplMean = $tplSum / $tplN;
            $tplVar = 0.0;
            foreach ($tpl as $pt) {
                $d = $pt['l'] - $tplMean;
                $tplVar += $d * $d;
            }
            for ($sy = -$maxDisp; $sy <= $maxDisp; $sy++) {
                for ($sx = -$maxDisp; $sx <= $maxDisp; $sx++) {
                    if ($ax + $sx < 0 || $ay + $sy < 0 || $ax + $sx + $aw >= $w || $ay + $sy + $ah >= $h) {
                        continue;
                    }
                    $fSum = 0.0;
                    /** @var list<float> $fVals */
                    $fVals = [];
                    foreach ($tpl as $pt) {
                        $lv = self::pixelLuma($frame, $ax + $sx + $pt['dx'], $ay + $sy + $pt['dy']);
                        $fVals[] = $lv;
                        $fSum += $lv;
                    }
                    $fMean = $fSum / $tplN;
                    $cov = 0.0;
                    $fVar = 0.0;
                    foreach ($tpl as $i => $pt) {
                        $da = $pt['l'] - $tplMean;
                        $db = $fVals[$i] - $fMean;
                        $cov += $da * $db;
                        $fVar += $db * $db;
                    }
                    $den = sqrt($tplVar * $fVar);
                    $ncc = $den > 1e-6 ? ($cov / $den) : 1.0;
                    if ($ncc > $bestScore + 1e-6 || (abs($ncc - $bestScore) <= 1e-6 && hypot((float)$sx, (float)$sy) < hypot((float)$bestDx, (float)$bestDy))) {
                        $bestScore = $ncc;
                        $bestDx = $sx;
                        $bestDy = $sy;
                    }
                }
            }
        }

        $nccShiftPct = (hypot((float)$bestDx, (float)$bestDy) / $fw) * 100.0;

        return [
            'centroid_shift_pct' => round($centroidShiftPct, 3),
            'ncc_shift_pct'      => round($nccShiftPct, 3),
            'max_shift_pct'      => round(max($centroidShiftPct, $nccShiftPct), 3),
        ];
    }

    /**
     * Inspect an MP4 file using ffprobe + binary MP4 top-level atom offsets (moov before mdat = +faststart).
     *
     * @return array{
     *     ok: bool,
     *     codec_name: string,
     *     profile: string,
     *     level: int,
     *     pix_fmt: string,
     *     width: int,
     *     height: int,
     *     moov_offset: int,
     *     mdat_offset: int,
     *     faststart: bool,
     *     error: string
     * }
     */
    public static function inspectMp4(string $mp4Path): array
    {
        $empty = [
            'ok'          => false,
            'codec_name'  => '',
            'profile'     => '',
            'level'       => 999,
            'pix_fmt'     => '',
            'width'       => 0,
            'height'      => 0,
            'moov_offset' => -1,
            'mdat_offset' => -1,
            'faststart'   => false,
            'error'       => '',
        ];
        if (!is_file($mp4Path) || filesize($mp4Path) < 128) {
            $empty['error'] = 'MP4 missing or empty: ' . $mp4Path;
            return $empty;
        }

        $ffprobeBin = is_executable('/opt/homebrew/bin/ffprobe') ? '/opt/homebrew/bin/ffprobe' : 'ffprobe';
        $proc = proc_open(
            [
                $ffprobeBin,
                '-v', 'error',
                '-select_streams', 'v:0',
                '-show_entries', 'stream=codec_name,profile,level,pix_fmt,width,height',
                '-of', 'json',
                $mp4Path,
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($proc)) {
            $empty['error'] = 'Could not spawn ffprobe';
            return $empty;
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            $empty['error'] = 'ffprobe failed: ' . trim($stderr);
            return $empty;
        }

        $decoded = json_decode($stdout, true);
        if (!is_array($decoded) || !isset($decoded['streams'][0]) || !is_array($decoded['streams'][0])) {
            $empty['error'] = 'ffprobe returned no video stream';
            return $empty;
        }
        $stream = $decoded['streams'][0];

        // Parse top-level ISO BMFF atoms to confirm moov precedes mdat (+faststart)
        $moovOffset = -1;
        $mdatOffset = -1;
        $fh = fopen($mp4Path, 'rb');
        if (is_resource($fh)) {
            $fileSize = (int)filesize($mp4Path);
            $offset = 0;
            while ($offset + 8 <= $fileSize) {
                fseek($fh, $offset);
                $hdr = fread($fh, 8);
                if (!is_string($hdr) || strlen($hdr) < 8) {
                    break;
                }
                /** @var array{size: int}|false $unpacked */
                $unpacked = unpack('Nsize', substr($hdr, 0, 4));
                if ($unpacked === false) {
                    break;
                }
                $size = $unpacked['size'];
                $type = substr($hdr, 4, 4);
                if ($type === 'moov' && $moovOffset < 0) {
                    $moovOffset = $offset;
                }
                if ($type === 'mdat' && $mdatOffset < 0) {
                    $mdatOffset = $offset;
                }
                if ($size === 1) {
                    $ext = fread($fh, 8);
                    if (!is_string($ext) || strlen($ext) < 8) {
                        break;
                    }
                    /** @var array{size64: int}|false $u64 */
                    $u64 = unpack('Jsize64', $ext);
                    if ($u64 === false || $u64['size64'] < 16) {
                        break;
                    }
                    $offset += $u64['size64'];
                } elseif ($size === 0) {
                    break;
                } elseif ($size < 8) {
                    break;
                } else {
                    $offset += $size;
                }
            }
            fclose($fh);
        }

        $codec = strtolower((string)($stream['codec_name'] ?? ''));
        $profile = (string)($stream['profile'] ?? '');
        $level = (int)($stream['level'] ?? 999);
        $pixFmt = strtolower((string)($stream['pix_fmt'] ?? ''));
        $faststart = $moovOffset >= 0 && $mdatOffset >= 0 && $moovOffset < $mdatOffset;

        return [
            'ok'          => true,
            'codec_name'  => $codec,
            'profile'     => $profile,
            'level'       => $level,
            'pix_fmt'     => $pixFmt,
            'width'       => (int)($stream['width'] ?? 0),
            'height'      => (int)($stream['height'] ?? 0),
            'moov_offset' => $moovOffset,
            'mdat_offset' => $mdatOffset,
            'faststart'   => $faststart,
            'error'       => '',
        ];
    }

    /**
     * Build an isolated SQLite :memory: PDO containing Living Heirloom tables.
     */
    private static function createIsolatedSqlitePdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(
            'CREATE TABLE family_living_motion_jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                job_id TEXT NOT NULL UNIQUE,
                user_id TEXT NOT NULL,
                fam_code TEXT NOT NULL,
                cache_key TEXT NOT NULL,
                provider TEXT NOT NULL,
                motion_preset TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT "processing",
                external_job_id TEXT NULL,
                progress_percent INTEGER NOT NULL DEFAULT 0,
                progress_label TEXT NULL,
                video_url TEXT NULL,
                poster_url TEXT NULL,
                audio_url TEXT NULL,
                keyframes_json TEXT NULL,
                meta_json TEXT NULL,
                error_message TEXT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $pdo->exec(
            'CREATE TABLE family_living_heirlooms (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id TEXT NOT NULL,
                fam_code TEXT NOT NULL,
                ancestor_name TEXT NOT NULL,
                era_year TEXT NULL,
                image_url TEXT NOT NULL,
                story_note TEXT NULL,
                video_url TEXT NULL,
                motion_preset TEXT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )'
        );

        // Suppress MySQL INFORMATION_SCHEMA DDL checks during isolated SQLite test execution
        $refMotion = new ReflectionProperty(LivingMotionVideoService::class, 'schemaEnsured');
        $refMotion->setAccessible(true);
        $refMotion->setValue(null, true);

        if (class_exists(HeritagePhotoRestoreService::class)) {
            $refClass = new ReflectionClass(HeritagePhotoRestoreService::class);
            if ($refClass->hasProperty('schemaEnsured')) {
                $prop = $refClass->getProperty('schemaEnsured');
                $prop->setAccessible(true);
                $prop->setValue(null, true);
            }
        }

        return $pdo;
    }

    /**
     * Load image bytes from a local /public/uploads/... URL or raw binary/data-URI.
     */
    private function loadImageFromOutput(string $ref): ?GdImage
    {
        if ($ref === '') {
            return null;
        }
        $bytes = '';
        if (str_starts_with($ref, '/public/')) {
            $path = self::ROOT_DIR . $ref;
            if (is_file($path)) {
                $this->tempFiles[] = $path;
                $bytes = (string)file_get_contents($path);
            }
        } elseif (str_starts_with($ref, 'data:image/')) {
            $comma = strpos($ref, ',');
            if ($comma !== false) {
                $decoded = base64_decode(substr($ref, $comma + 1), true);
                if (is_string($decoded)) {
                    $bytes = $decoded;
                }
            }
        } elseif (is_file($ref)) {
            $bytes = (string)file_get_contents($ref);
        } else {
            $bytes = $ref;
        }
        if ($bytes === '') {
            return null;
        }
        $im = @imagecreatefromstring($bytes);
        return $im instanceof GdImage ? $im : null;
    }

    /**
     * Track generated public upload files for post-test cleanup.
     *
     * @param array<string, mixed> $result
     */
    private function trackGeneratedUrls(array $result): void
    {
        foreach (['video_url', 'poster_url', 'audio_url', 'original_url', 'restored_url'] as $key) {
            $val = $result[$key] ?? null;
            if (is_string($val) && str_starts_with($val, '/public/uploads/')) {
                $this->tempFiles[] = self::ROOT_DIR . $val;
            }
        }
        foreach (['keyframes', 'pre_zoompan_frames'] as $listKey) {
            $list = $result[$listKey] ?? null;
            if (is_array($list)) {
                foreach ($list as $item) {
                    if (is_string($item) && str_starts_with($item, '/public/uploads/')) {
                        $this->tempFiles[] = self::ROOT_DIR . $item;
                    }
                }
            }
        }
    }

    /**
     * Run KPIs 1, 2, 3, 4, 5 and optionally merge KPI 6 & KPI 7 summaries.
     *
     * @return list<KpiRow>
     */
    public function runAll(?string $kpi6JsonPath = null, ?string $kpi7JsonPath = null): array
    {
        $pdo = self::createIsolatedSqlitePdo();
        /** @var list<KpiRow> $rows */
        $rows = [];

        // Offline deterministic transport (exercises real GroupFaceTileCompositor + fallback expression synthesis without external API flakiness)
        $offlineTransport = static fn(string $url, array $headers, string $body, int $timeout): array => [
            'code' => 503,
            'body' => '{"error":"offline_deterministic_kpi_test"}',
        ];
        $motionSvc = new LivingMotionVideoService($offlineTransport);

        // =====================================================================
        // KPI 1 & KPI 2: Multi-Subject Motion Parity + Background/Head Stability
        // =====================================================================
        $groupFixture = $this->buildThreePersonGroupFixture();
        $coupleFixture = $this->buildCloseUpCoupleFixture();

        $t0 = microtime(true);
        $groupRes = $motionSvc->startGeneration($pdo, 'kpi_u1', 'KPIFAM', [
            'image_source'     => 'data:image/jpeg;base64,' . base64_encode($groupFixture['jpeg']),
            'motion_preset'    => 'group_celebration',
            'group_photo'      => true,
            'face_boxes'       => $groupFixture['face_boxes'],
            'cinematic_polish' => true,
            'output_format'    => 'portrait',
            'force_regenerate' => true,
        ]);
        $groupRenderSec = microtime(true) - $t0;
        $this->trackGeneratedUrls($groupRes);

        $coupleRes = $motionSvc->startGeneration($pdo, 'kpi_u2', 'KPIFAM', [
            'image_source'     => 'data:image/jpeg;base64,' . base64_encode($coupleFixture['jpeg']),
            'motion_preset'    => 'warm_embrace',
            'group_photo'      => true,
            'face_boxes'       => $coupleFixture['face_boxes'],
            'cinematic_polish' => true,
            'output_format'    => 'portrait',
            'force_regenerate' => true,
        ]);
        $this->trackGeneratedUrls($coupleRes);

        $evalMotionScenario = function (string $label, array $fixture, array $res): array {
            $framesRaw = $res['pre_zoompan_frames'] ?? ($res['keyframes'] ?? []);
            if (!is_array($framesRaw)) {
                $framesRaw = [];
            }

            /** @var list<GdImage> $imgs */
            $imgs = [];
            foreach ($framesRaw as $fRef) {
                if (is_string($fRef)) {
                    $im = $this->loadImageFromOutput($fRef);
                    if ($im instanceof GdImage) {
                        $imgs[] = $im;
                    }
                }
            }

            // Fallback: if pre_zoompan_frames wasn't populated with base at index 0, prepend normalized base
            $baseImg = null;
            if (count($imgs) >= 2) {
                $baseImg = $imgs[0];
                $peakImgs = array_slice($imgs, 1);
            } else {
                $norm = (new LivingMotionVideoService())->normaliseSourceImage($fixture['jpeg'], true);
                $baseImg = @imagecreatefromstring($norm['jpeg']);
                $peakImgs = $imgs;
            }

            $faceBoxes = $res['face_boxes_used'] ?? $fixture['face_boxes'];
            if (!is_array($faceBoxes) || $faceBoxes === []) {
                $faceBoxes = $fixture['face_boxes'];
            }

            /** @var list<float> $faceDeltas */
            $faceDeltas = [];
            $minBgSsim = 1.0;
            $maxCentroidShiftPct = 0.0;

            if ($baseImg instanceof GdImage && $peakImgs !== []) {
                $imgW = imagesx($baseImg);
                $imgH = imagesy($baseImg);

                // Measure KPI 1 (mouth/cheek ΔY per face across peak expression frames)
                foreach ($faceBoxes as $box) {
                    $fx = (float)$box['x'] * $imgW;
                    $fy = (float)$box['y'] * $imgH;
                    $fw = (float)$box['w'] * $imgW;
                    $fh = (float)$box['h'] * $imgH;
                    $mouthCheekRoi = [
                        'x' => (int)round($fx + 0.15 * $fw),
                        'y' => (int)round($fy + 0.42 * $fh),
                        'w' => max(8, (int)round(0.70 * $fw)),
                        'h' => max(8, (int)round(0.46 * $fh)),
                    ];
                    $bestDelta = 0.0;
                    foreach ($peakImgs as $pImg) {
                        $d = self::computeMeanLuminanceDelta($baseImg, $pImg, $mouthCheekRoi);
                        if ($d > $bestDelta) {
                            $bestDelta = $d;
                        }
                    }
                    $faceDeltas[] = round($bestDelta, 3);
                }

                // Measure KPI 2 across peak frames AND mid-crossfade blended frames
                foreach ($peakImgs as $pImg) {
                    $midImg = self::blendMidCrossfade($baseImg, $pImg);
                    foreach ([$pImg, $midImg] as $candImg) {
                        $bgSsim = self::computeNonFaceBackgroundSsim($baseImg, $candImg, $faceBoxes);
                        if ($bgSsim < $minBgSsim) {
                            $minBgSsim = $bgSsim;
                        }
                        foreach ($faceBoxes as $box) {
                            $shift = self::computeFaceCentroidShiftPct($baseImg, $candImg, $box);
                            if ($shift['max_shift_pct'] > $maxCentroidShiftPct) {
                                $maxCentroidShiftPct = $shift['max_shift_pct'];
                            }
                        }
                    }
                    imagedestroy($midImg);
                }
            } else {
                $minBgSsim = 0.0;
                $maxCentroidShiftPct = 100.0;
            }

            foreach ($imgs as $im) {
                imagedestroy($im);
            }
            if ($baseImg instanceof GdImage && !in_array($baseImg, $imgs, true)) {
                imagedestroy($baseImg);
            }

            $minDelta = $faceDeltas !== [] ? min($faceDeltas) : 0.0;
            $maxDelta = $faceDeltas !== [] ? max($faceDeltas) : 0.0;
            $ratio = $maxDelta > 1e-6 ? ($minDelta / $maxDelta) : 0.0;

            return [
                'label'              => $label,
                'face_tiles_used'    => (int)($res['face_tiles_used'] ?? 0),
                'frame_count'        => count($framesRaw),
                'face_deltas'        => $faceDeltas,
                'min_delta'          => round($minDelta, 3),
                'max_delta'          => round($maxDelta, 3),
                'ratio'              => round($ratio, 3),
                'min_bg_ssim'        => round($minBgSsim, 4),
                'max_centroid_shift' => round($maxCentroidShiftPct, 3),
            ];
        };

        $grpStats = $evalMotionScenario('3-Person Group', $groupFixture, $groupRes);
        $cplStats = $evalMotionScenario('2-Person Close-Up Couple', $coupleFixture, $coupleRes);

        $kpi1MinDelta = min($grpStats['min_delta'], $cplStats['min_delta']);
        $kpi1MinRatio = min($grpStats['ratio'], $cplStats['ratio']);
        $kpi1Pass = $grpStats['face_deltas'] !== []
            && $cplStats['face_deltas'] !== []
            && $grpStats['min_delta'] >= 4.5
            && $grpStats['ratio'] >= 0.45
            && $cplStats['min_delta'] >= 4.5
            && $cplStats['ratio'] >= 0.45
            && $grpStats['face_tiles_used'] >= 3
            && $cplStats['face_tiles_used'] >= 2;

        $rows[] = [
            'id'       => 'KPI 1',
            'name'     => 'Multi-Subject Motion Parity',
            'measured' => sprintf('min ΔY=%.2f, ratio=%.2f (tiles: 3p=%d, 2p=%d)', $kpi1MinDelta, $kpi1MinRatio, $grpStats['face_tiles_used'], $cplStats['face_tiles_used']),
            'target'   => '100% faces ΔY>=4.5 & ratio>=0.45 (3p + close-up 2p)',
            'passed'   => $kpi1Pass,
            'details'  => [
                sprintf('3-Person deltas=[%s], ratio=%.3f, tiles=%d, frames=%d', implode(', ', $grpStats['face_deltas']), $grpStats['ratio'], $grpStats['face_tiles_used'], $grpStats['frame_count']),
                sprintf('2-Person Close-Up deltas=[%s], ratio=%.3f, tiles=%d, frames=%d', implode(', ', $cplStats['face_deltas']), $cplStats['ratio'], $cplStats['face_tiles_used'], $cplStats['frame_count']),
            ],
        ];

        // Pipeline filter audit for KPI 2: zero transition=dissolve or default minterpolate
        $motionSrc = (string)file_get_contents(self::ROOT_DIR . '/app/services/LivingMotionVideoService.php');
        $hasDissolveTransition = (bool)preg_match('/xfade=transition=dissolve/i', $motionSrc);
        $defaultModeLightweight = (bool)preg_match("/DEFAULT_FFMPEG_MODE\s*=\s*'lightweight'/", $motionSrc);
        $hasActiveMinterpolateInDefault = (bool)preg_match('/renderLightweightVideoMp4[\s\S]{0,4000}minterpolate/i', $motionSrc);

        $kpi2MinSsim = min($grpStats['min_bg_ssim'], $cplStats['min_bg_ssim']);
        $kpi2MaxShift = max($grpStats['max_centroid_shift'], $cplStats['max_centroid_shift']);
        $kpi2Pass = $kpi2MinSsim >= 0.98
            && $kpi2MaxShift <= 3.5
            && !$hasDissolveTransition
            && $defaultModeLightweight
            && !$hasActiveMinterpolateInDefault;

        $rows[] = [
            'id'       => 'KPI 2',
            'name'     => 'Background & Head-Anchor Stability',
            'measured' => sprintf('bg SSIM=%.4f, shift=%.2f%%, dissolve=%s, defaultMinterp=%s', $kpi2MinSsim, $kpi2MaxShift, $hasDissolveTransition ? 'YES' : 'no', $hasActiveMinterpolateInDefault ? 'YES' : 'no'),
            'target'   => 'bg SSIM>=0.98, shift<=3.5%, zero dissolve/minterpolate',
            'passed'   => $kpi2Pass,
            'details'  => [
                sprintf('3-Person bg SSIM=%.4f, max centroid shift=%.2f%%', $grpStats['min_bg_ssim'], $grpStats['max_centroid_shift']),
                sprintf('2-Person Close-Up bg SSIM=%.4f, max centroid shift=%.2f%%', $cplStats['min_bg_ssim'], $cplStats['max_centroid_shift']),
            ],
        ];

        // =====================================================================
        // KPI 3 & KPI 4: Heritage Scratch/Stain Eradication + Colourisation Fidelity
        // =====================================================================
        $scratchFixture = $this->buildScratchedAndStainedFixtures();
        $bwFixture = $this->buildBwPortraitFixture();

        $restoreBombMs = 999.0;
        $restoreBombRejected = false;

        if (!class_exists(HeritagePhotoRestoreService::class)) {
            $rows[] = [
                'id'       => 'KPI 3',
                'name'     => 'Scratch, Crease & Stain Eradication',
                'measured' => 'HeritagePhotoRestoreService not yet found',
                'target'   => '>=90% anomaly reduction & landmark SSIM>=0.88',
                'passed'   => false,
                'details'  => ['Waiting for @heritage-restore to create App\\services\\HeritagePhotoRestoreService'],
            ];
            $rows[] = [
                'id'       => 'KPI 4',
                'name'     => 'Natural Colourisation Fidelity',
                'measured' => 'HeritagePhotoRestoreService not yet found',
                'target'   => 'colour S in [0.18,0.58] H in [8,45]; B&W S<=0.06',
                'passed'   => false,
                'details'  => ['Waiting for @heritage-restore to create App\\services\\HeritagePhotoRestoreService'],
            ];
        } else {
            $restoreSvc = $this->instantiateRestoreService($offlineTransport);

            // KPI 3: Scratched & Stained portrait -> HeritagePhotoRestoreService
            $resScratch = $this->invokeRestorePhoto($restoreSvc, $pdo, 'kpi_r1', 'KPIFAM', [
                'image_source' => 'data:image/png;base64,' . base64_encode($scratchFixture['damaged_png']),
                'colourise'    => true,
                'auto_frame'   => false,
                'face_boxes'   => [$scratchFixture['face_box']],
            ]);
            $this->trackGeneratedUrls($resScratch);

            $cleanIm = @imagecreatefromstring($scratchFixture['clean_png']);
            $restoredScratchIm = $this->loadImageFromOutput((string)($resScratch['restored_url'] ?? ''));

            $anomalyReductionPct = 0.0;
            $landmarkSsim = 0.0;
            $damagedCount = count($scratchFixture['anomaly_coords']);
            $remainingCount = $damagedCount;

            if ($cleanIm instanceof GdImage && $restoredScratchIm instanceof GdImage) {
                $restoredAligned = $this->ensureSameDimensions($restoredScratchIm, imagesx($cleanIm), imagesy($cleanIm));
                $remainingCount = 0;
                foreach ($scratchFixture['anomaly_coords'] as $pt) {
                    $yc = self::pixelLuma($cleanIm, $pt['x'], $pt['y']);
                    $yr = self::pixelLuma($restoredAligned, $pt['x'], $pt['y']);
                    if (abs($yr - $yc) >= 22.0) {
                        $remainingCount++;
                    }
                }
                $anomalyReductionPct = $damagedCount > 0
                    ? ((($damagedCount - $remainingCount) / $damagedCount) * 100.0)
                    : 0.0;

                $landmarkSsim = self::computeWindowedSsim(
                    $cleanIm,
                    $restoredAligned,
                    $scratchFixture['landmark_roi'],
                    $scratchFixture['anomaly_lookup'],
                    8,
                    4
                );
                if ($restoredAligned !== $restoredScratchIm) {
                    imagedestroy($restoredAligned);
                }
            }
            if ($cleanIm instanceof GdImage) {
                imagedestroy($cleanIm);
            }
            if ($restoredScratchIm instanceof GdImage) {
                imagedestroy($restoredScratchIm);
            }

            $kpi3Pass = $anomalyReductionPct >= 90.0 && $landmarkSsim >= 0.88;
            $rows[] = [
                'id'       => 'KPI 3',
                'name'     => 'Scratch, Crease & Stain Eradication',
                'measured' => sprintf('reduction=%.1f%% (%d->%d px), landmark SSIM=%.4f', $anomalyReductionPct, $damagedCount, $remainingCount, $landmarkSsim),
                'target'   => '>=90.0% anomaly reduction & landmark SSIM>=0.88',
                'passed'   => $kpi3Pass,
                'details'  => [
                    sprintf('Damaged anomaly pixels=%d, remaining after restore=%d (%.2f%% eradicated)', $damagedCount, $remainingCount, $anomalyReductionPct),
                    sprintf('Undamaged facial landmark SSIM=%.4f (target >= 0.88)', $landmarkSsim),
                ],
            ];

            // KPI 4: B&W Fixture -> colourise=true AND colourise=false
            $resColour = $this->invokeRestorePhoto($restoreSvc, $pdo, 'kpi_r2', 'KPIFAM', [
                'image_source' => 'data:image/png;base64,' . base64_encode($bwFixture['bw_png']),
                'colourise'    => true,
                'auto_frame'   => false,
                'face_boxes'   => [$bwFixture['face_box']],
            ]);
            $this->trackGeneratedUrls($resColour);

            $resBw = $this->invokeRestorePhoto($restoreSvc, $pdo, 'kpi_r3', 'KPIFAM', [
                'image_source' => 'data:image/png;base64,' . base64_encode($bwFixture['bw_png']),
                'colourise'    => false,
                'auto_frame'   => false,
                'face_boxes'   => [$bwFixture['face_box']],
            ]);
            $this->trackGeneratedUrls($resBw);

            $colourIm = $this->loadImageFromOutput((string)($resColour['restored_url'] ?? ''));
            $bwOutIm = $this->loadImageFromOutput((string)($resBw['restored_url'] ?? ''));

            $skinMeanS = 0.0;
            $skinMeanH = 0.0;
            $bwMeanS = 1.0;

            if ($colourIm instanceof GdImage) {
                $alignedCol = $this->ensureSameDimensions($colourIm, $bwFixture['width'], $bwFixture['height']);
                $roi = $bwFixture['skin_roi'];
                $sumS = 0.0;
                $sinH = 0.0;
                $cosH = 0.0;
                $n = 0;
                for ($y = $roi['y']; $y < $roi['y'] + $roi['h']; $y++) {
                    for ($x = $roi['x']; $x < $roi['x'] + $roi['w']; $x++) {
                        $rgb = (int)imagecolorat($alignedCol, $x, $y);
                        $hsv = self::rgbToHsv(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                        $sumS += $hsv['s'];
                        $rad = deg2rad($hsv['h']);
                        $sinH += sin($rad);
                        $cosH += cos($rad);
                        $n++;
                    }
                }
                if ($n > 0) {
                    $skinMeanS = $sumS / $n;
                    $ang = rad2deg(atan2($sinH / $n, $cosH / $n));
                    $skinMeanH = $ang < 0.0 ? ($ang + 360.0) : $ang;
                }
                if ($alignedCol !== $colourIm) {
                    imagedestroy($alignedCol);
                }
                imagedestroy($colourIm);
            }

            if ($bwOutIm instanceof GdImage) {
                $bwW = imagesx($bwOutIm);
                $bwH = imagesy($bwOutIm);
                $sumBwS = 0.0;
                $cntBw = 0;
                for ($y = 0; $y < $bwH; $y += 2) {
                    for ($x = 0; $x < $bwW; $x += 2) {
                        $rgb = (int)imagecolorat($bwOutIm, $x, $y);
                        $hsv = self::rgbToHsv(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                        $sumBwS += $hsv['s'];
                        $cntBw++;
                    }
                }
                $bwMeanS = ($sumBwS / $cntBw);
                imagedestroy($bwOutIm);
            }

            $kpi4Pass = ($skinMeanS >= 0.18 && $skinMeanS <= 0.58)
                && ($skinMeanH >= 8.0 && $skinMeanH <= 45.0)
                && ($bwMeanS <= 0.06);

            $rows[] = [
                'id'       => 'KPI 4',
                'name'     => 'Natural Colourisation Fidelity',
                'measured' => sprintf('colour skin S=%.3f H=%.1f°; B&W S=%.4f', $skinMeanS, $skinMeanH, $bwMeanS),
                'target'   => 'colour S in [0.18,0.58] & H in [8°,45°]; B&W S<=0.06',
                'passed'   => $kpi4Pass,
                'details'  => [
                    sprintf('colourise=true skin ROI: mean S=%.4f, circular mean H=%.2f°', $skinMeanS, $skinMeanH),
                    sprintf('colourise=false full image: mean S=%.5f (target <= 0.06)', $bwMeanS),
                ],
            ];

            // Also test bomb rejection speed on HeritagePhotoRestoreService
            $bombPng = self::makePngHeaderBomb(5000, 5000);
            $tb0 = microtime(true);
            try {
                $this->invokeRestorePhoto($restoreSvc, $pdo, 'kpi_bomb', 'KPIFAM', [
                    'image_source' => 'data:image/png;base64,' . base64_encode($bombPng),
                    'colourise'    => true,
                ]);
            } catch (Throwable $e) {
                $restoreBombRejected = str_contains($e->getMessage(), '4096')
                    || str_contains($e->getMessage(), '16.7')
                    || str_contains(strtolower($e->getMessage()), 'dimension')
                    || str_contains(strtolower($e->getMessage()), 'large');
            }
            $restoreBombMs = (microtime(true) - $tb0) * 1000.0;
        }

        // =====================================================================
        // KPI 5: Namecheap Performance & Encoding Guardrails
        // =====================================================================
        $bombPng = self::makePngHeaderBomb(5000, 5000);
        $tbMotion0 = microtime(true);
        $motionBombRejected = false;
        try {
            $motionSvc->normaliseSourceImage($bombPng, false);
        } catch (InvalidArgumentException $e) {
            $motionBombRejected = str_contains($e->getMessage(), '4096') || str_contains($e->getMessage(), '16.7');
        }
        $motionBombMs = (microtime(true) - $tbMotion0) * 1000.0;
        $maxBombMs = class_exists(HeritagePhotoRestoreService::class)
            ? max($motionBombMs, $restoreBombMs)
            : $motionBombMs;

        $mp4Rel = (string)($groupRes['video_url'] ?? '');
        $mp4Abs = str_starts_with($mp4Rel, '/public/') ? (self::ROOT_DIR . $mp4Rel) : '';
        $probe = self::inspectMp4($mp4Abs);

        $peakMemMb = memory_get_peak_usage(true) / (1024 * 1024);
        $codecOk = $probe['ok']
            && $probe['codec_name'] === 'h264'
            && stripos($probe['profile'], 'main') !== false
            && $probe['level'] <= 31
            && $probe['pix_fmt'] === 'yuv420p'
            && $probe['faststart'];

        $bombOk = $motionBombRejected
            && (!class_exists(HeritagePhotoRestoreService::class) || $restoreBombRejected)
            && $maxBombMs < 15.0;

        $kpi5Pass = $groupRenderSec <= 18.0
            && $peakMemMb <= 192.0
            && $bombOk
            && $codecOk;

        $rows[] = [
            'id'       => 'KPI 5',
            'name'     => 'Namecheap Perf & Encoding Guardrails',
            'measured' => sprintf(
                'render=%.2fs, peak=%.1fMB, bomb=%.2fms, %s/%s/L%d/%s/faststart=%s',
                $groupRenderSec,
                $peakMemMb,
                $maxBombMs,
                $probe['codec_name'] !== '' ? $probe['codec_name'] : 'none',
                $probe['profile'] !== '' ? $probe['profile'] : 'none',
                $probe['level'],
                $probe['pix_fmt'] !== '' ? $probe['pix_fmt'] : 'none',
                $probe['faststart'] ? 'yes' : 'no'
            ),
            'target'   => '<=18s, <=192MB, bomb<15ms, h264 Main L<=31 yuv420p +faststart',
            'passed'   => $kpi5Pass,
            'details'  => [
                sprintf('Group render wall-clock=%.3fs, PHP peak memory=%.2f MB', $groupRenderSec, $peakMemMb),
                sprintf('Bomb reject: motion=%s (%.2fms), restore=%s (%.2fms)', $motionBombRejected ? 'OK' : 'FAIL', $motionBombMs, $restoreBombRejected ? 'OK' : 'N/A', $restoreBombMs),
                sprintf('ffprobe: ok=%s codec=%s profile=%s level=%d pix_fmt=%s moov=%d mdat=%d err=%s', $probe['ok'] ? 'yes' : 'no', $probe['codec_name'], $probe['profile'], $probe['level'], $probe['pix_fmt'], $probe['moov_offset'], $probe['mdat_offset'], $probe['error']),
            ],
        ];

        // =====================================================================
        // KPI 6 & KPI 7: Optional external JSON summaries from Live Browser QA & Static/Regression Gate
        // =====================================================================
        if ($kpi6JsonPath !== null && is_file($kpi6JsonPath)) {
            $k6 = json_decode((string)file_get_contents($kpi6JsonPath), true);
            if (is_array($k6)) {
                $rows[] = [
                    'id'       => 'KPI 6',
                    'name'     => 'Live Browser & Mobile UX Gate',
                    'measured' => (string)($k6['measured'] ?? 'See details'),
                    'target'   => '0 errors, 0px overflow, slider 0-100%, >=44px targets, PiP safe, Now Make It Move',
                    'passed'   => (bool)($k6['passed'] ?? false),
                    'details'  => is_array($k6['details'] ?? null) ? array_values(array_map('strval', $k6['details'])) : [],
                ];
            }
        } else {
            $rows[] = [
                'id'       => 'KPI 6',
                'name'     => 'Live Browser & Mobile UX Gate',
                'measured' => 'Run live browser QA pass (--kpi6-json)',
                'target'   => '0 errors, 0px overflow, slider 0-100%, >=44px targets, PiP safe, Now Make It Move',
                'passed'   => false,
                'details'  => ['Pass --kpi6-json=/path/to/kpi6.json after authenticated browser verification'],
            ];
        }

        if ($kpi7JsonPath !== null && is_file($kpi7JsonPath)) {
            $k7 = json_decode((string)file_get_contents($kpi7JsonPath), true);
            if (is_array($k7)) {
                $rows[] = [
                    'id'       => 'KPI 7',
                    'name'     => 'Zero Static Analysis & Regression Defects',
                    'measured' => (string)($k7['measured'] ?? 'See details'),
                    'target'   => 'php -l, PHPStan L8, blade lint, security/eng gates, all 4 heirloom suites PASS',
                    'passed'   => (bool)($k7['passed'] ?? false),
                    'details'  => is_array($k7['details'] ?? null) ? array_values(array_map('strval', $k7['details'])) : [],
                ];
            }
        } else {
            $rows[] = [
                'id'       => 'KPI 7',
                'name'     => 'Zero Static Analysis & Regression Defects',
                'measured' => 'Run static & regression pass (--kpi7-json)',
                'target'   => 'php -l, PHPStan L8, blade lint, security/eng gates, all 4 heirloom suites PASS',
                'passed'   => false,
                'details'  => ['Pass --kpi7-json=/path/to/kpi7.json after single-flight static & regression run'],
            ];
        }

        return $rows;
    }

    /**
     * Instantiate HeritagePhotoRestoreService with optional injectable HTTP transport.
     *
     * @param callable(string, array<int, string>, string, int): array{code: int, body: string} $offlineTransport
     */
    private function instantiateRestoreService(callable $offlineTransport): object
    {
        $ref = new ReflectionClass(HeritagePhotoRestoreService::class);
        $ctor = $ref->getConstructor();
        if ($ctor !== null && $ctor->getNumberOfParameters() >= 1) {
            return $ref->newInstance($offlineTransport);
        }
        return $ref->newInstance();
    }

    /**
     * Invoke the restore entry point on HeritagePhotoRestoreService using its canonical signature.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function invokeRestorePhoto(
        object $service,
        PDO $pdo,
        string $userId,
        string $famCode,
        array $payload
    ): array {
        if (method_exists($service, 'restorePhoto')) {
            /** @var array<string, mixed> $res */
            $res = $service->restorePhoto($pdo, $userId, $famCode, $payload);
            return $res;
        }
        if (method_exists($service, 'startRestore')) {
            /** @var array<string, mixed> $res */
            $res = $service->startRestore($pdo, $userId, $famCode, $payload);
            return $res;
        }
        if (method_exists($service, 'restore')) {
            /** @var array<string, mixed> $res */
            $res = $service->restore($pdo, $userId, $famCode, $payload);
            return $res;
        }
        throw new RuntimeException('HeritagePhotoRestoreService has no restorePhoto/startRestore/restore method');
    }

    private function ensureSameDimensions(GdImage $im, int $targetW, int $targetH): GdImage
    {
        $safeW = max(1, $targetW);
        $safeH = max(1, $targetH);
        if (imagesx($im) === $safeW && imagesy($im) === $safeH) {
            return $im;
        }
        $dst = imagecreatetruecolor($safeW, $safeH);
        if (!$dst instanceof GdImage) {
            return $im;
        }
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $safeW, $safeH, imagesx($im), imagesy($im));
        return $dst;
    }

    public function cleanup(): void
    {
        foreach (array_unique($this->tempFiles) as $path) {
            if (is_file($path) && str_contains($path, '/public/uploads/heirloom-videos/')) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];
    }
}

// =========================================================================
// CLI Runner
// =========================================================================
$kpi6Json = null;
$kpi7Json = null;
$strictAll7 = false;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--kpi6-json=')) {
        $kpi6Json = substr($arg, strlen('--kpi6-json='));
    } elseif (str_starts_with($arg, '--kpi7-json=')) {
        $kpi7Json = substr($arg, strlen('--kpi7-json='));
    } elseif ($arg === '--strict-all-7') {
        $strictAll7 = true;
    }
}

$harness = new AutonomousHeirloomKpiHarness();
try {
    $rows = $harness->runAll($kpi6Json, $kpi7Json);

    echo "\n=== AUTONOMOUS HEIRLOOM 7-KPI SCORECARD ===\n";
    echo str_repeat('-', 122) . "\n";
    printf("| %-6s | %-34s | %-42s | %-22s | %-6s |\n", 'KPI', 'Metric', 'Measured Value', 'Target', 'Status');
    echo str_repeat('-', 122) . "\n";

    $passCount = 0;
    $corePassCount = 0;
    foreach ($rows as $row) {
        $status = $row['passed'] ? 'PASS' : 'FAIL';
        if ($row['passed']) {
            $passCount++;
            if (in_array($row['id'], ['KPI 1', 'KPI 2', 'KPI 3', 'KPI 4', 'KPI 5'], true)) {
                $corePassCount++;
            }
        }
        printf(
            "| %-6s | %-34s | %-42s | %-22s | %-6s |\n",
            $row['id'],
            substr($row['name'], 0, 34),
            substr($row['measured'], 0, 42),
            substr($row['target'], 0, 22),
            $status
        );
    }
    echo str_repeat('-', 122) . "\n";
    printf("SUMMARY: %d/7 KPIs PASS (Core PHP/CV KPIs 1-5: %d/5)\n\n", $passCount, $corePassCount);

    foreach ($rows as $row) {
        echo sprintf("[%s] %s — %s\n", $row['passed'] ? 'PASS' : 'FAIL', $row['id'], $row['name']);
        echo sprintf("  Measured: %s\n", $row['measured']);
        echo sprintf("  Target:   %s\n", $row['target']);
        foreach ($row['details'] as $detail) {
            echo "  - {$detail}\n";
        }
    }

    if ($strictAll7) {
        exit($passCount === 7 ? 0 : 1);
    }
    exit($corePassCount === 5 ? 0 : 1);
} finally {
    $harness->cleanup();
}
