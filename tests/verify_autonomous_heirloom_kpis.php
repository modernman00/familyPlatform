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
     * Fixture E: 8-Person Multi-Generation Heritage Group Portrait (5 adults edge-to-edge + 3 children,
     * crisp micro-textured white/cream lace garments + degraded hazy/yellowed/softened input).
     *
     * @return array{
     *     clean_png: string,
     *     degraded_png: string,
     *     width: int,
     *     height: int,
     *     face_boxes: list<FaceBox>,
     *     face_rois: list<array{label: string, box: FaceBox, landmark_roi: PixelRect, skin_roi: PixelRect}>,
     *     garment_rois: list<PixelRect>
     * }
     */
    public function buildEightPersonHeritageGroupFixture(): array
    {
        $w = 800;
        $h = 512;
        $im = imagecreatetruecolor($w, $h);
        if (!$im instanceof GdImage) {
            throw new RuntimeException('Failed to allocate 8-person fixture canvas');
        }
        self::paintRichTexturedBackdrop($im, $w, $h, 7);

        /** @var list<FaceBox> $boxes */
        $boxes = [
            ['x' => 0.04, 'y' => 0.14, 'w' => 0.12, 'h' => 0.22], // Adult left edge
            ['x' => 0.22, 'y' => 0.16, 'w' => 0.12, 'h' => 0.22], // Adult mid-left
            ['x' => 0.44, 'y' => 0.15, 'w' => 0.12, 'h' => 0.22], // Adult centre
            ['x' => 0.65, 'y' => 0.16, 'w' => 0.12, 'h' => 0.22], // Adult mid-right
            ['x' => 0.83, 'y' => 0.13, 'w' => 0.12, 'h' => 0.22], // Adult right edge
            ['x' => 0.17, 'y' => 0.52, 'w' => 0.11, 'h' => 0.20], // Child left
            ['x' => 0.45, 'y' => 0.50, 'w' => 0.11, 'h' => 0.20], // Child centre
            ['x' => 0.73, 'y' => 0.52, 'w' => 0.11, 'h' => 0.20], // Child right
        ];
        $labels = [
            'adult_left_edge', 'adult_mid_left', 'adult_centre', 'adult_mid_right',
            'adult_right_edge', 'child_left', 'child_centre', 'child_right',
        ];
        $skins = [
            ['r' => 136, 'g' => 90,  'b' => 62],
            ['r' => 158, 'g' => 106, 'b' => 74],
            ['r' => 148, 'g' => 98,  'b' => 68],
            ['r' => 152, 'g' => 102, 'b' => 72],
            ['r' => 140, 'g' => 94,  'b' => 64],
            ['r' => 164, 'g' => 112, 'b' => 78],
            ['r' => 156, 'g' => 104, 'b' => 74],
            ['r' => 160, 'g' => 108, 'b' => 76],
        ];
        $creamShirt = ['r' => 232, 'g' => 230, 'b' => 226];
        $geleCols = [
            ['r' => 156, 'g' => 38, 'b' => 84],
            ['r' => 38,  'g' => 54, 'b' => 112],
            ['r' => 138, 'g' => 42, 'b' => 78],
        ];

        // Paint crisp micro-textured neutral white/cream lace panels on garments + gele/caps
        foreach ($boxes as $idx => $box) {
            self::paintPortraitSubject($im, $w, $h, $box, $skins[$idx], $creamShirt);
            $cx = (int)round(($box['x'] + $box['w'] * 0.5) * $w);
            $fy = (int)round($box['y'] * $h);
            $fw = (int)round($box['w'] * $w);
            $fh = (int)round($box['h'] * $h);
            // Decorate gele / fila headwear on alternating adults
            if ($idx < 5) {
                $hc = $geleCols[$idx % count($geleCols)];
                $capCol = (int)imagecolorallocate($im, $hc['r'], $hc['g'], $hc['b']);
                imagefilledellipse($im, $cx, max(8, $fy + (int)round($fh * 0.04)), (int)round($fw * 1.15), (int)round($fh * 0.34), $capCol);
            }
            // Add high-frequency micro-lace embroidery pattern on garment chest/torso
            $laceDark = (int)imagecolorallocate($im, 198, 196, 192);
            $laceBright = (int)imagecolorallocate($im, 244, 243, 240);
            $gx0 = max(4, $cx - (int)round($fw * 0.52));
            $gx1 = min($w - 5, $cx + (int)round($fw * 0.52));
            $gy0 = min($h - 24, $fy + $fh + 4);
            $gy1 = min($h - 4, $gy0 + (int)round($fh * 0.52));
            for ($ly = $gy0; $ly < $gy1; $ly += 4) {
                for ($lx = $gx0; $lx < $gx1; $lx += 4) {
                    imagesetpixel($im, $lx, $ly, (($lx + $ly) % 8 === 0) ? $laceBright : $laceDark);
                }
            }
        }

        // Dedicated crisp white/cream lace garment swatches along bottom for stable micro-detail & neutral white-balance ΔE
        /** @var list<PixelRect> $garmentRois */
        $garmentRois = [
            ['x' => 30,  'y' => 452, 'w' => 76, 'h' => 44],
            ['x' => 352, 'y' => 452, 'w' => 84, 'h' => 44],
            ['x' => 668, 'y' => 452, 'w' => 76, 'h' => 44],
        ];
        $baseLace = (int)imagecolorallocate($im, 234, 234, 232);
        $stitchLace = (int)imagecolorallocate($im, 192, 192, 190);
        $hiLace = (int)imagecolorallocate($im, 246, 246, 244);
        foreach ($garmentRois as $gr) {
            imagefilledrectangle($im, $gr['x'], $gr['y'], $gr['x'] + $gr['w'], $gr['y'] + $gr['h'], $baseLace);
            for ($ly = $gr['y'] + 2; $ly < $gr['y'] + $gr['h'] - 2; $ly += 3) {
                for ($lx = $gr['x'] + 2; $lx < $gr['x'] + $gr['w'] - 2; $lx += 3) {
                    imagesetpixel($im, $lx, $ly, ((($lx + $ly) & 1) === 0) ? $hiLace : $stitchLace);
                }
            }
        }

        ob_start();
        imagepng($im);
        $cleanPng = (string)ob_get_clean();

        // Build degraded vintage version: soft blur + lifted milky haze + warm yellow/amber age fade
        $deg = imagecreatefromstring($cleanPng);
        if (!$deg instanceof GdImage) {
            imagedestroy($im);
            throw new RuntimeException('Failed to clone 8-person fixture for degradation');
        }
        imagefilter($deg, IMG_FILTER_GAUSSIAN_BLUR);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = (int)imagecolorat($deg, $x, $y);
                $rv = (int)round((($rgb >> 16) & 0xFF) * 0.72 + 48 + 14);
                $gv = (int)round((($rgb >> 8) & 0xFF) * 0.72 + 48 + 9);
                $bv = (int)round(($rgb & 0xFF) * 0.72 + 48 - 14);
                $rv = max(0, min(255, $rv));
                $gv = max(0, min(255, $gv));
                $bv = max(0, min(255, $bv));
                imagesetpixel($deg, $x, $y, ($rv << 16) | ($gv << 8) | $bv);
            }
        }
        ob_start();
        imagepng($deg);
        $degradedPng = (string)ob_get_clean();
        imagedestroy($im);
        imagedestroy($deg);

        $faceRois = [];
        foreach ($boxes as $idx => $box) {
            $faceRois[] = [
                'label'        => $labels[$idx],
                'box'          => $box,
                'landmark_roi' => [
                    'x' => (int)round(($box['x'] + 0.14 * $box['w']) * $w),
                    'y' => (int)round(($box['y'] + 0.24 * $box['h']) * $h),
                    'w' => (int)round(0.72 * $box['w'] * $w),
                    'h' => (int)round(0.60 * $box['h'] * $h),
                ],
                'skin_roi'     => [
                    'x' => (int)round(($box['x'] + 0.20 * $box['w']) * $w),
                    'y' => (int)round(($box['y'] + 0.48 * $box['h']) * $h),
                    'w' => (int)round(0.60 * $box['w'] * $w),
                    'h' => (int)round(0.22 * $box['h'] * $h),
                ],
            ];
        }

        return [
            'clean_png'    => $cleanPng,
            'degraded_png' => $degradedPng,
            'width'        => $w,
            'height'       => $h,
            'face_boxes'   => $boxes,
            'face_rois'    => $faceRois,
            'garment_rois' => $garmentRois,
        ];
    }

    /**
     * Fixture F: Bordered Physical Print Snapshot (576x640 with 28px album border) containing
     * scratches, fold crease, water stains, and clipped phone-flash specular glare.
     *
     * @return array{
     *     clean_interior_png: string,
     *     bordered_damaged_png: string,
     *     inner_width: int,
     *     inner_height: int,
     *     outer_width: int,
     *     outer_height: int,
     *     face_box_inner: FaceBox,
     *     face_box_outer: FaceBox,
     *     anomaly_coords: list<array{x: int, y: int}>
     * }
     */
    public function buildDamagedBorderedGlareFixture(): array
    {
        $iw = 520;
        $ih = 584;
        $border = 28;
        $ow = $iw + ($border * 2);
        $oh = $ih + ($border * 2);
        $faceInner = ['x' => 0.28, 'y' => 0.20, 'w' => 0.44, 'h' => 0.42];
        $faceOuter = [
            'x' => ($border + $faceInner['x'] * $iw) / $ow,
            'y' => ($border + $faceInner['y'] * $ih) / $oh,
            'w' => ($faceInner['w'] * $iw) / $ow,
            'h' => ($faceInner['h'] * $ih) / $oh,
        ];

        $clean = imagecreatetruecolor($iw, $ih);
        if (!$clean instanceof GdImage) {
            throw new RuntimeException('Failed to allocate bordered clean fixture');
        }
        self::paintRichTexturedBackdrop($clean, $iw, $ih, 9);
        self::paintPortraitSubject($clean, $iw, $ih, $faceInner, ['r' => 162, 'g' => 112, 'b' => 80], ['r' => 62, 'g' => 54, 'b' => 48]);

        ob_start();
        imagepng($clean);
        $cleanInteriorPng = (string)ob_get_clean();

        $damaged = imagecreatefromstring($cleanInteriorPng);
        if (!$damaged instanceof GdImage) {
            imagedestroy($clean);
            throw new RuntimeException('Failed to clone bordered damaged fixture');
        }

        $whiteScratch = (int)imagecolorallocate($damaged, 252, 250, 248);
        $foldCrease = (int)imagecolorallocate($damaged, 245, 243, 240);
        $darkStain = (int)imagecolorallocate($damaged, 16, 12, 8);
        $flashGlare = (int)imagecolorallocate($damaged, 254, 254, 254);

        // Scratches + fold crease + speckles + stains + phone-flash glare patch on non-white backdrop
        imagesetthickness($damaged, 2);
        imageline($damaged, 54, 48, 174, 410, $whiteScratch);
        imageline($damaged, 160, 145, 344, 164, $whiteScratch);
        imageline($damaged, 120, 448, 396, 474, $foldCrease);
        imagesetthickness($damaged, 1);

        foreach ([[88, 164], [116, 232], [418, 224], [216, 190], [294, 290]] as [$sx, $sy]) {
            imagefilledellipse($damaged, $sx, $sy, 4, 4, $whiteScratch);
        }
        imagefilledellipse($damaged, 108, 338, 22, 18, $darkStain);
        imagefilledellipse($damaged, 396, 298, 24, 18, $darkStain);
        imagefilledellipse($damaged, 396, 86, 30, 22, $flashGlare);

        /** @var list<array{x: int, y: int}> $anomalyCoords */
        $anomalyCoords = [];
        for ($y = 0; $y < $ih; $y++) {
            for ($x = 0; $x < $iw; $x++) {
                $yc = self::pixelLuma($clean, $x, $y);
                $yd = self::pixelLuma($damaged, $x, $y);
                if (abs($yd - $yc) >= 22.0) {
                    $anomalyCoords[] = ['x' => $x, 'y' => $y];
                }
            }
        }

        $bordered = imagecreatetruecolor($ow, $oh);
        if (!$bordered instanceof GdImage) {
            imagedestroy($clean);
            imagedestroy($damaged);
            throw new RuntimeException('Failed to allocate outer bordered frame');
        }
        $albumBorderCol = (int)imagecolorallocate($bordered, 16, 14, 12);
        imagefilledrectangle($bordered, 0, 0, $ow - 1, $oh - 1, $albumBorderCol);
        imagecopy($bordered, $damaged, $border, $border, 0, 0, $iw, $ih);

        ob_start();
        imagepng($bordered);
        $borderedDamagedPng = (string)ob_get_clean();

        imagedestroy($clean);
        imagedestroy($damaged);
        imagedestroy($bordered);

        return [
            'clean_interior_png'   => $cleanInteriorPng,
            'bordered_damaged_png' => $borderedDamagedPng,
            'inner_width'          => $iw,
            'inner_height'         => $ih,
            'outer_width'          => $ow,
            'outer_height'         => $oh,
            'face_box_inner'       => $faceInner,
            'face_box_outer'       => $faceOuter,
            'anomaly_coords'       => $anomalyCoords,
        ];
    }

    /**
     * Fixture G: 7-Person Multi-Generation Group Video Portrait (768x512 JPEG):
     * 5 adults across full width (including far-left & far-right edges) wearing tall colourful
     * headwraps/caps spanning y = 0.02..0.14 above faces starting at ymin = 0.14, plus 2 children in front row.
     *
     * @return array{
     *     jpeg: string,
     *     width: int,
     *     height: int,
     *     face_boxes: list<FaceBox>,
     *     labels: list<string>,
     *     headwear_rois: list<PixelRect>,
     *     headwear_strip: PixelRect
     * }
     */
    public function buildSevenPersonGroupVideoFixture(): array
    {
        $w = 768;
        $h = 512;
        $im = imagecreatetruecolor($w, $h);
        if (!$im instanceof GdImage) {
            throw new RuntimeException('Failed to allocate 7-person group video fixture');
        }
        self::paintRichTexturedBackdrop($im, $w, $h, 11);

        /** @var list<FaceBox> $boxes */
        $boxes = [
            ['x' => 0.03, 'y' => 0.14, 'w' => 0.12, 'h' => 0.22], // Adult 1 (far-left edge)
            ['x' => 0.22, 'y' => 0.16, 'w' => 0.12, 'h' => 0.22], // Adult 2 (mid-left)
            ['x' => 0.44, 'y' => 0.14, 'w' => 0.12, 'h' => 0.22], // Adult 3 (centre)
            ['x' => 0.66, 'y' => 0.16, 'w' => 0.12, 'h' => 0.22], // Adult 4 (mid-right)
            ['x' => 0.85, 'y' => 0.14, 'w' => 0.12, 'h' => 0.22], // Adult 5 (far-right edge)
            ['x' => 0.27, 'y' => 0.54, 'w' => 0.11, 'h' => 0.20], // Child 1 (front-left)
            ['x' => 0.62, 'y' => 0.54, 'w' => 0.11, 'h' => 0.20], // Child 2 (front-right)
        ];
        $labels = [
            'adult_far_left',
            'adult_mid_left',
            'adult_centre',
            'adult_mid_right',
            'adult_far_right',
            'child_front_left',
            'child_front_right',
        ];
        $skins = [
            ['r' => 142, 'g' => 94,  'b' => 64],
            ['r' => 164, 'g' => 112, 'b' => 78],
            ['r' => 150, 'g' => 100, 'b' => 68],
            ['r' => 168, 'g' => 116, 'b' => 82],
            ['r' => 136, 'g' => 90,  'b' => 62],
            ['r' => 158, 'g' => 106, 'b' => 74],
            ['r' => 152, 'g' => 102, 'b' => 72],
        ];
        $shirts = [
            ['r' => 36,  'g' => 74,  'b' => 126],
            ['r' => 144, 'g' => 48,  'b' => 74],
            ['r' => 44,  'g' => 106, 'b' => 82],
            ['r' => 118, 'g' => 74,  'b' => 42],
            ['r' => 78,  'g' => 46,  'b' => 118],
            ['r' => 182, 'g' => 128, 'b' => 44],
            ['r' => 48,  'g' => 122, 'b' => 144],
        ];
        $headwrapCols = [
            ['r' => 214, 'g' => 34,  'b' => 96],  // Magenta gele
            ['r' => 224, 'g' => 164, 'b' => 24],  // Royal gold cap
            ['r' => 26,  'g' => 172, 'b' => 96],  // Emerald headwrap
            ['r' => 36,  'g' => 96,  'b' => 218], // Cobalt fila
            ['r' => 228, 'g' => 72,  'b' => 46],  // Coral-crimson gele
        ];

        /** @var list<PixelRect> $headwearRois */
        $headwearRois = [];

        // Paint back-row adults first, then tall colourful headwraps/caps at y = 0.02..0.14
        for ($i = 0; $i < 5; $i++) {
            $box = $boxes[$i];
            self::paintPortraitSubject($im, $w, $h, $box, $skins[$i], $shirts[$i]);

            $hc = $headwrapCols[$i];
            $wrapMain = (int)imagecolorallocate($im, $hc['r'], $hc['g'], $hc['b']);
            $wrapStripe = (int)imagecolorallocate(
                $im,
                self::clampByte(min(255, $hc['r'] + 28)),
                self::clampByte(min(255, $hc['g'] + 28)),
                self::clampByte(min(255, $hc['b'] + 28))
            );
            $wrapTrim = (int)imagecolorallocate(
                $im,
                self::clampByte(max(12, $hc['r'] - 48)),
                self::clampByte(max(12, $hc['g'] - 48)),
                self::clampByte(max(12, $hc['b'] - 48))
            );

            $cx = (int)round(($box['x'] + $box['w'] * 0.5) * $w);
            $wrapW = (int)round($box['w'] * $w * 1.18);
            $topY = (int)round(0.02 * $h);
            $botY = (int)round(0.14 * $h);
            $wrapH = max(16, $botY - $topY);
            $midY = $topY + (int)round($wrapH * 0.52);

            // Tall pleated headwrap / cap occupying y = 0.02..0.14
            imagefilledellipse($im, $cx, $midY, $wrapW, $wrapH, $wrapMain);
            $crownX0 = max(2, $cx - (int)round($wrapW * 0.36));
            $crownX1 = min($w - 3, $cx + (int)round($wrapW * 0.36));
            imagefilledrectangle($im, $crownX0, $topY + 2, $crownX1, $botY - 2, $wrapMain);
            // Pleated texture lines for crisp SSIM & ghosting sensitivity
            for ($py = $topY + 6; $py <= $botY - 6; $py += 8) {
                imageline($im, $crownX0 + 2, $py, $crownX1 - 2, $py, $wrapStripe);
                imageline($im, $crownX0 + 2, $py + 2, $crownX1 - 2, $py + 2, $wrapTrim);
            }

            $headwearRois[] = [
                'x' => max(0, $cx - (int)round($wrapW * 0.42)),
                'y' => $topY,
                'w' => min($w - max(0, $cx - (int)round($wrapW * 0.42)), (int)round($wrapW * 0.84)),
                'h' => $wrapH,
            ];
        }

        // Paint front-row children on top of lower torsos
        for ($i = 5; $i < 7; $i++) {
            self::paintPortraitSubject($im, $w, $h, $boxes[$i], $skins[$i], $shirts[$i]);
        }

        ob_start();
        imagejpeg($im, null, 95);
        $jpeg = (string)ob_get_clean();
        imagedestroy($im);

        return [
            'jpeg'           => $jpeg,
            'width'          => $w,
            'height'         => $h,
            'face_boxes'     => $boxes,
            'labels'         => $labels,
            'headwear_rois'  => $headwearRois,
            'headwear_strip' => [
                'x' => 0,
                'y' => (int)round(0.02 * $h),
                'w' => $w,
                'h' => (int)round(0.12 * $h),
            ],
        ];
    }

    /**
     * Strict luminance SSIM outside only each face's inner facial-expression ellipse (y >= box.y),
     * so background, clothing, hats, and tall headwraps (y = 0.02..0.14) are all INCLUDED in the SSIM check.
     *
     * @param list<FaceBox> $faceBoxes
     */
    public static function computeGroupBackgroundAndHeadwearSsim(GdImage $base, GdImage $frame, array $faceBoxes): float
    {
        $w = min(imagesx($base), imagesx($frame));
        $h = min(imagesy($base), imagesy($frame));

        /** @var array<string, true> $faceExclude */
        $faceExclude = [];
        foreach ($faceBoxes as $box) {
            $fyTop = max(0, (int)floor($box['y'] * $h));
            $cx = ($box['x'] + $box['w'] * 0.5) * $w;
            $cy = ($box['y'] + $box['h'] * 0.52) * $h;
            $rx = max(10.0, $box['w'] * $w * 0.54);
            $ry = max(10.0, $box['h'] * $h * 0.52);
            $xMin = max(0, (int)floor($cx - $rx));
            $xMax = min($w - 1, (int)ceil($cx + $rx));
            $yMin = max($fyTop, (int)floor($cy - $ry));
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
     * Parse xfade filter stages from LivingMotionVideoService::getLastFilterComplex().
     *
     * @return list<array{transition: string, duration: float, offset: float}>
     */
    public static function parseXfadeTransitions(string $filterComplex): array
    {
        $out = [];
        if (preg_match_all('/xfade=transition=([a-z0-9_]+):duration=([0-9.]+):offset=([0-9.]+)/i', $filterComplex, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                $out[] = [
                    'transition' => strtolower($m[1]),
                    'duration'   => (float)$m[2],
                    'offset'     => (float)$m[3],
                ];
            }
        }
        return $out;
    }

    /**
     * Decode a single frame at an exact timestamp (output-seeking) from an MP4 file via ffmpeg.
     */
    public static function decodeMp4FrameAtTimestamp(string $mp4Path, float $timestampSec): ?GdImage
    {
        if (!is_file($mp4Path) || filesize($mp4Path) < 128) {
            return null;
        }
        $ffmpegBin = is_executable('/opt/homebrew/bin/ffmpeg') ? '/opt/homebrew/bin/ffmpeg' : 'ffmpeg';
        $tmpPng = sys_get_temp_dir() . '/lm_kpi_frame_' . bin2hex(random_bytes(6)) . '.png';
        $proc = proc_open(
            [
                $ffmpegBin,
                '-nostdin',
                '-y',
                '-loglevel', 'error',
                '-i', $mp4Path,
                '-ss', sprintf('%.3f', max(0.0, $timestampSec)),
                '-frames:v', '1',
                $tmpPng,
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($proc)) {
            return null;
        }
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $im = null;
        if ($code === 0 && is_file($tmpPng) && filesize($tmpPng) > 64) {
            $bytes = (string)file_get_contents($tmpPng);
            $decoded = @imagecreatefromstring($bytes);
            if ($decoded instanceof GdImage) {
                $im = $decoded;
            }
        }
        if (is_file($tmpPng)) {
            @unlink($tmpPng);
        }
        return $im;
    }

    /**
     * Compute population standard deviation of a non-empty list of floats.
     *
     * @param list<float> $values
     */
    public static function computeStdDev(array $values): float
    {
        $n = count($values);
        if ($n < 2) {
            return 0.0;
        }
        $mean = array_sum($values) / $n;
        $sumSq = 0.0;
        foreach ($values as $v) {
            $d = $v - $mean;
            $sumSq += $d * $d;
        }
        return sqrt($sumSq / $n);
    }

    /**
     * Discrete 4-neighbour Laplacian variance over Rec.709 luminance inside ROI (texture micro-detail).
     *
     * @param PixelRect $roi
     */
    public static function computeLaplacianVariance(GdImage $im, array $roi): float
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $x0 = max(1, min($w - 2, $roi['x']));
        $y0 = max(1, min($h - 2, $roi['y']));
        $x1 = max($x0 + 1, min($w - 2, $roi['x'] + $roi['w'] - 1));
        $y1 = max($y0 + 1, min($h - 2, $roi['y'] + $roi['h'] - 1));

        $sum = 0.0;
        $sumSq = 0.0;
        $n = 0;
        for ($y = $y0; $y <= $y1; $y++) {
            for ($x = $x0; $x <= $x1; $x++) {
                $lap = (4.0 * self::pixelLuma($im, $x, $y))
                    - self::pixelLuma($im, $x - 1, $y)
                    - self::pixelLuma($im, $x + 1, $y)
                    - self::pixelLuma($im, $x, $y - 1)
                    - self::pixelLuma($im, $x, $y + 1);
                $sum += $lap;
                $sumSq += $lap * $lap;
                $n++;
            }
        }
        if ($n < 4) {
            return 0.0;
        }
        $mean = $sum / $n;
        return max(0.0, ($sumSq / $n) - ($mean * $mean));
    }

    /**
     * Mean CIE L*a*b* chroma cast (DeltaE from neutral grey axis: sqrt(a*^2 + b*^2)) inside ROI.
     *
     * @param PixelRect $roi
     */
    public static function computeCieLabNeutralDeltaE(GdImage $im, array $roi): float
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $x0 = max(0, min($w - 1, $roi['x']));
        $y0 = max(0, min($h - 1, $roi['y']));
        $x1 = max($x0 + 1, min($w, $roi['x'] + $roi['w']));
        $y1 = max($y0 + 1, min($h, $roi['y'] + $roi['h']));

        $sumR = 0.0;
        $sumG = 0.0;
        $sumB = 0.0;
        $n = 0;
        for ($y = $y0; $y < $y1; $y++) {
            for ($x = $x0; $x < $x1; $x++) {
                $rgb = (int)imagecolorat($im, $x, $y);
                $sumR += ($rgb >> 16) & 0xFF;
                $sumG += ($rgb >> 8) & 0xFF;
                $sumB += $rgb & 0xFF;
                $n++;
            }
        }
        if ($n === 0) {
            return 0.0;
        }

        $toLin = static function (float $v): float {
            $s = max(0.0, min(1.0, $v / 255.0));
            return $s <= 0.04045 ? ($s / 12.92) : ((($s + 0.055) / 1.055) ** 2.4);
        };
        $rl = $toLin($sumR / $n);
        $gl = $toLin($sumG / $n);
        $bl = $toLin($sumB / $n);

        // sRGB D65 -> XYZ
        $x = (0.4124564 * $rl + 0.3575761 * $gl + 0.1804375 * $bl) / 0.95047;
        $y = (0.2126729 * $rl + 0.7151522 * $gl + 0.0721750 * $bl) / 1.00000;
        $z = (0.0193339 * $rl + 0.1191920 * $gl + 0.9503041 * $bl) / 1.08883;

        $fLab = static function (float $t): float {
            return $t > 0.008856 ? ($t ** (1.0 / 3.0)) : ((7.787 * $t) + (16.0 / 116.0));
        };
        $fx = $fLab($x);
        $fy = $fLab($y);
        $fz = $fLab($z);
        $aStar = 500.0 * ($fx - $fy);
        $bStar = 200.0 * ($fy - $fz);
        return hypot($aStar, $bStar);
    }

    /**
     * Measure facial landmark (eyes/brows/mouth dark features) centroid drift as % of ROI width.
     * Invariant to global brightness/contrast haze lifts while detecting real geometric warping.
     *
     * @param PixelRect $roi
     */
    public static function computeDarkLandmarkDriftPct(GdImage $base, GdImage $frame, array $roi): float
    {
        $w = min(imagesx($base), imagesx($frame));
        $h = min(imagesy($base), imagesy($frame));
        $x0 = max(0, min($w - 1, $roi['x']));
        $y0 = max(0, min($h - 1, $roi['y']));
        $x1 = max($x0 + 1, min($w, $roi['x'] + $roi['w']));
        $y1 = max($y0 + 1, min($h, $roi['y'] + $roi['h']));
        $rw = max(1, $x1 - $x0);

        $sumA = 0.0;
        $sumB = 0.0;
        $cnt = 0;
        for ($y = $y0; $y < $y1; $y++) {
            for ($x = $x0; $x < $x1; $x++) {
                $sumA += self::pixelLuma($base, $x, $y);
                $sumB += self::pixelLuma($frame, $x, $y);
                $cnt++;
            }
        }
        $meanA = $cnt > 0 ? ($sumA / $cnt) : 128.0;
        $meanB = $cnt > 0 ? ($sumB / $cnt) : 128.0;

        $wA = 0.0;
        $cxA = 0.0;
        $cyA = 0.0;
        $wB = 0.0;
        $cxB = 0.0;
        $cyB = 0.0;
        for ($y = $y0; $y < $y1; $y++) {
            for ($x = $x0; $x < $x1; $x++) {
                $dA = max(0.0, $meanA - self::pixelLuma($base, $x, $y));
                $dB = max(0.0, $meanB - self::pixelLuma($frame, $x, $y));
                $wA += $dA;
                $cxA += $x * $dA;
                $cyA += $y * $dA;
                $wB += $dB;
                $cxB += $x * $dB;
                $cyB += $y * $dB;
            }
        }
        if ($wA <= 1e-6 || $wB <= 1e-6) {
            return 0.0;
        }
        $dx = ($cxB / $wB) - ($cxA / $wA);
        $dy = ($cyB / $wB) - ($cyA / $wA);
        return (hypot($dx, $dy) / $rw) * 100.0;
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
     *     fps: float,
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
            'fps'         => 0.0,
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
                '-show_entries', 'stream=codec_name,profile,level,pix_fmt,width,height,r_frame_rate,avg_frame_rate',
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
        $fps = 0.0;
        foreach (['avg_frame_rate', 'r_frame_rate'] as $fpsKey) {
            $rawRate = (string)($stream[$fpsKey] ?? '');
            if (preg_match('/^(\d+)\/(\d+)$/', $rawRate, $rm) === 1 && (int)$rm[2] > 0) {
                $candFps = ((float)$rm[1]) / ((float)$rm[2]);
                if ($candFps > 0.1) {
                    $fps = round($candFps, 2);
                    break;
                }
            }
        }
        $faststart = $moovOffset >= 0 && $mdatOffset >= 0 && $moovOffset < $mdatOffset;

        return [
            'ok'          => true,
            'codec_name'  => $codec,
            'profile'     => $profile,
            'level'       => $level,
            'pix_fmt'     => $pixFmt,
            'width'       => (int)($stream['width'] ?? 0),
            'height'      => (int)($stream['height'] ?? 0),
            'fps'         => $fps,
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
        // KPI R1..R6: 6 Heritage Restoration Quality KPIs (Dual-Engine Python + PHP/GD)
        // =====================================================================
        if (class_exists(HeritagePhotoRestoreService::class)) {
            $group8Fix = $this->buildEightPersonHeritageGroupFixture();
            $glareBorderFix = $this->buildDamagedBorderedGlareFixture();
            $restoreSvc = $this->instantiateRestoreService($offlineTransport);

            $evalEngine = function (bool $forcePhpGd, string $engineTag) use ($restoreSvc, $pdo, $group8Fix, $glareBorderFix): array {
                $t0 = microtime(true);
                $gRes = $this->invokeRestorePhoto($restoreSvc, $pdo, 'kpi_rq_' . $engineTag, 'KPIFAM', [
                    'image_source' => 'data:image/png;base64,' . base64_encode($group8Fix['degraded_png']),
                    'colourise'    => true,
                    'auto_frame'   => false,
                    'face_boxes'   => $group8Fix['face_boxes'],
                    'force_local'  => true,
                    'force_php_gd' => $forcePhpGd,
                ]);
                $gSec = microtime(true) - $t0;
                $this->trackGeneratedUrls($gRes);

                $t1 = microtime(true);
                $bRes = $this->invokeRestorePhoto($restoreSvc, $pdo, 'kpi_rqb_' . $engineTag, 'KPIFAM', [
                    'image_source' => 'data:image/png;base64,' . base64_encode($glareBorderFix['bordered_damaged_png']),
                    'colourise'    => true,
                    'auto_frame'   => true,
                    'face_boxes'   => [$glareBorderFix['face_box_outer']],
                    'force_local'  => true,
                    'force_php_gd' => $forcePhpGd,
                ]);
                $bSec = microtime(true) - $t1;
                $this->trackGeneratedUrls($bRes);

                $cleanIm = @imagecreatefromstring($group8Fix['clean_png']);
                $degIm = @imagecreatefromstring($group8Fix['degraded_png']);
                $restIm = $this->loadImageFromOutput((string)($gRes['restored_url'] ?? ''));

                $maxDrift = 999.0;
                $minSsim = 0.0;
                $minLapRatio = 999.0;
                $maxLapRatio = 0.0;
                $minSkinS = 1.0;
                $maxSkinS = 0.0;
                $minSkinH = 360.0;
                $maxSkinH = 0.0;
                $maxGarmentDeltaE = 999.0;
                $facesPassed = 0;
                $totalFaces = count($group8Fix['face_rois']);
                $faceDetails = [];

                if ($cleanIm instanceof GdImage && $degIm instanceof GdImage && $restIm instanceof GdImage) {
                    $alignedRest = $this->ensureSameDimensions($restIm, $group8Fix['width'], $group8Fix['height']);
                    $maxDrift = 0.0;
                    $minSsim = 1.0;

                    foreach ($group8Fix['face_rois'] as $fRoi) {
                        $shift = self::computeFaceCentroidShiftPct($cleanIm, $alignedRest, $fRoi['box']);
                        $darkDrift = self::computeDarkLandmarkDriftPct($cleanIm, $alignedRest, $fRoi['landmark_roi']);
                        $fDrift = max($shift['ncc_shift_pct'], $darkDrift);
                        $fSsim = self::computeWindowedSsim($cleanIm, $alignedRest, $fRoi['landmark_roi'], null, 8, 2);

                        $lapDeg = max(0.01, self::computeLaplacianVariance($degIm, $fRoi['landmark_roi']));
                        $lapRest = self::computeLaplacianVariance($alignedRest, $fRoi['landmark_roi']);
                        $fLapRatio = $lapRest / $lapDeg;

                        $sRoi = $fRoi['skin_roi'];
                        $sumS = 0.0;
                        $sinH = 0.0;
                        $cosH = 0.0;
                        $cnt = 0;
                        for ($py = $sRoi['y']; $py < $sRoi['y'] + $sRoi['h']; $py++) {
                            for ($px = $sRoi['x']; $px < $sRoi['x'] + $sRoi['w']; $px++) {
                                $rgb = (int)imagecolorat($alignedRest, $px, $py);
                                $hsv = self::rgbToHsv(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                                $sumS += $hsv['s'];
                                $rad = deg2rad($hsv['h']);
                                $sinH += sin($rad);
                                $cosH += cos($rad);
                                $cnt++;
                            }
                        }
                        $fSat = $cnt > 0 ? ($sumS / $cnt) : 0.0;
                        $fHue = $cnt > 0 ? rad2deg(atan2($sinH / $cnt, $cosH / $cnt)) : 0.0;
                        if ($fHue < 0.0) {
                            $fHue += 360.0;
                        }

                        $maxDrift = max($maxDrift, $fDrift);
                        $minSsim = min($minSsim, $fSsim);
                        $minLapRatio = min($minLapRatio, $fLapRatio);
                        $maxLapRatio = max($maxLapRatio, $fLapRatio);
                        $minSkinS = min($minSkinS, $fSat);
                        $maxSkinS = max($maxSkinS, $fSat);
                        $minSkinH = min($minSkinH, $fHue);
                        $maxSkinH = max($maxSkinH, $fHue);

                        $fOk = ($fDrift < 2.5)
                            && ($fSsim >= 0.85)
                            && ($fLapRatio >= 1.25 && $fLapRatio <= 3.50)
                            && ($fSat >= 0.20 && $fSat <= 0.52)
                            && ($fHue >= 12.0 && $fHue <= 38.0);
                        if ($fOk) {
                            $facesPassed++;
                        }
                        $faceDetails[] = sprintf(
                            '%s[%s]: drift=%.2f%% ssim=%.3f lap=%.2fx S=%.3f H=%.1f°',
                            $fRoi['label'],
                            $fOk ? 'OK' : 'FAIL',
                            $fDrift,
                            $fSsim,
                            $fLapRatio,
                            $fSat,
                            $fHue
                        );
                    }

                    $maxGarmentDeltaE = 0.0;
                    foreach ($group8Fix['garment_rois'] as $gRoi) {
                        $lapDegG = max(0.01, self::computeLaplacianVariance($degIm, $gRoi));
                        $lapRestG = self::computeLaplacianVariance($alignedRest, $gRoi);
                        $gRatio = $lapRestG / $lapDegG;
                        $minLapRatio = min($minLapRatio, $gRatio);
                        $maxLapRatio = max($maxLapRatio, $gRatio);
                        $de = self::computeCieLabNeutralDeltaE($alignedRest, $gRoi);
                        $maxGarmentDeltaE = max($maxGarmentDeltaE, $de);
                    }

                    if ($alignedRest !== $restIm) {
                        imagedestroy($alignedRest);
                    }
                }
                if ($cleanIm instanceof GdImage) {
                    imagedestroy($cleanIm);
                }
                if ($degIm instanceof GdImage) {
                    imagedestroy($degIm);
                }
                if ($restIm instanceof GdImage) {
                    imagedestroy($restIm);
                }

                // Evaluate Fixture F (border trim + scratch/crease/stain/flash-glare removal >= 95%)
                $cleanIntIm = @imagecreatefromstring($glareBorderFix['clean_interior_png']);
                $bOutIm = $this->loadImageFromOutput((string)($bRes['restored_url'] ?? ''));
                $borderMetrics = is_array($bRes['restoration_metrics'] ?? null) ? $bRes['restoration_metrics'] : [];
                $borderTrimmed = !empty($borderMetrics['border_trimmed'])
                    && ((int)($bRes['width'] ?? $glareBorderFix['outer_width']) < $glareBorderFix['outer_width'])
                    && ((int)($bRes['height'] ?? $glareBorderFix['outer_height']) < $glareBorderFix['outer_height']);

                $glareDefectCount = count($glareBorderFix['anomaly_coords']);
                $glareRem = $glareDefectCount;
                $glareRedPct = 0.0;
                if ($cleanIntIm instanceof GdImage && $bOutIm instanceof GdImage) {
                    $alignedB = $this->ensureSameDimensions($bOutIm, $glareBorderFix['inner_width'], $glareBorderFix['inner_height']);
                    $glareRem = 0;
                    foreach ($glareBorderFix['anomaly_coords'] as $pt) {
                        $yc = self::pixelLuma($cleanIntIm, $pt['x'], $pt['y']);
                        $yr = self::pixelLuma($alignedB, $pt['x'], $pt['y']);
                        if (abs($yr - $yc) >= 22.0) {
                            $glareRem++;
                        }
                    }
                    $glareRedPct = $glareDefectCount > 0 ? ((($glareDefectCount - $glareRem) / $glareDefectCount) * 100.0) : 0.0;
                    if ($alignedB !== $bOutIm) {
                        imagedestroy($alignedB);
                    }
                }
                if ($cleanIntIm instanceof GdImage) {
                    imagedestroy($cleanIntIm);
                }
                if ($bOutIm instanceof GdImage) {
                    imagedestroy($bOutIm);
                }

                $r1Ok = ($maxDrift < 2.5) && ($minSsim >= 0.85);
                $r2Ok = ($minLapRatio >= 1.25) && ($maxLapRatio <= 3.50);
                $r3Ok = ($minSkinS >= 0.20) && ($maxSkinS <= 0.52) && ($minSkinH >= 12.0) && ($maxSkinH <= 38.0) && ($maxGarmentDeltaE <= 8.0);
                $r4Ok = $borderTrimmed && ($glareRedPct >= 95.0);
                $r5Ok = ($facesPassed === $totalFaces) && ($totalFaces >= 8);

                return [
                    'tier_g'        => (string)($gRes['tier'] ?? ''),
                    'tier_b'        => (string)($bRes['tier'] ?? ''),
                    'elapsed_max'   => max($gSec, $bSec),
                    'elapsed_g'     => $gSec,
                    'elapsed_b'     => $bSec,
                    'max_drift'     => $maxDrift,
                    'min_ssim'      => $minSsim,
                    'min_lap'       => $minLapRatio,
                    'max_lap'       => $maxLapRatio,
                    'min_s'         => $minSkinS,
                    'max_s'         => $maxSkinS,
                    'min_h'         => $minSkinH,
                    'max_h'         => $maxSkinH,
                    'max_de'        => $maxGarmentDeltaE,
                    'border_trim'   => $borderTrimmed,
                    'out_w'         => (int)($bRes['width'] ?? 0),
                    'out_h'         => (int)($bRes['height'] ?? 0),
                    'defect_pct'    => $glareRedPct,
                    'defect_rem'    => $glareRem,
                    'defect_tot'    => $glareDefectCount,
                    'faces_ok'      => $facesPassed,
                    'faces_tot'     => $totalFaces,
                    'face_details'  => $faceDetails,
                    'r1_ok'         => $r1Ok,
                    'r2_ok'         => $r2Ok,
                    'r3_ok'         => $r3Ok,
                    'r4_ok'         => $r4Ok,
                    'r5_ok'         => $r5Ok,
                    'all_r1_r5_ok'  => ($r1Ok && $r2Ok && $r3Ok && $r4Ok && $r5Ok),
                ];
            };

            $pyEval = $evalEngine(false, 'py');
            $phpEval = $evalEngine(true, 'php');
            $rqPeakMb = memory_get_peak_usage(true) / (1024 * 1024);

            $r1Pass = $pyEval['r1_ok'] && $phpEval['r1_ok'];
            $r2Pass = $pyEval['r2_ok'] && $phpEval['r2_ok'];
            $r3Pass = $pyEval['r3_ok'] && $phpEval['r3_ok'];
            $r4Pass = $pyEval['r4_ok'] && $phpEval['r4_ok'];
            $r5Pass = $pyEval['r5_ok'] && $phpEval['r5_ok'];
            $r6Pass = ($pyEval['elapsed_max'] <= 12.0)
                && ($phpEval['elapsed_max'] <= 12.0)
                && ($rqPeakMb <= 192.0)
                && $pyEval['all_r1_r5_ok']
                && $phpEval['all_r1_r5_ok'];

            $rows[] = [
                'id'       => 'KPI R1',
                'name'     => 'Per-Face Identity Lock (8 Faces)',
                'measured' => sprintf('py: drift=%.2f%% ssim=%.3f | php: drift=%.2f%% ssim=%.3f', $pyEval['max_drift'], $pyEval['min_ssim'], $phpEval['max_drift'], $phpEval['min_ssim']),
                'target'   => 'all 8 faces drift<2.5% & SSIM>=0.85',
                'passed'   => $r1Pass,
                'details'  => [
                    sprintf('Python (%s): max drift=%.3f%%, min SSIM=%.4f', $pyEval['tier_g'], $pyEval['max_drift'], $pyEval['min_ssim']),
                    sprintf('PHP/GD (%s): max drift=%.3f%%, min SSIM=%.4f', $phpEval['tier_g'], $phpEval['max_drift'], $phpEval['min_ssim']),
                ],
            ];
            $rows[] = [
                'id'       => 'KPI R2',
                'name'     => 'Texture & Fabric Micro-Detail',
                'measured' => sprintf('py: %.2fx..%.2fx | php: %.2fx..%.2fx', $pyEval['min_lap'], $pyEval['max_lap'], $phpEval['min_lap'], $phpEval['max_lap']),
                'target'   => 'Laplacian var ratio in [1.25x, 3.50x]',
                'passed'   => $r2Pass,
                'details'  => [
                    sprintf('Python skin & lace Laplacian variance ratio min=%.2fx max=%.2fx', $pyEval['min_lap'], $pyEval['max_lap']),
                    sprintf('PHP/GD skin & lace Laplacian variance ratio min=%.2fx max=%.2fx', $phpEval['min_lap'], $phpEval['max_lap']),
                ],
            ];
            $rows[] = [
                'id'       => 'KPI R3',
                'name'     => 'Skin Warmth & White-Balance Chroma',
                'measured' => sprintf('py: S=%.2f..%.2f H=%.0f..%.0f° ΔE=%.1f | php: ΔE=%.1f', $pyEval['min_s'], $pyEval['max_s'], $pyEval['min_h'], $pyEval['max_h'], $pyEval['max_de'], $phpEval['max_de']),
                'target'   => 'S[0.20,0.52] H[12°,38°] garment ΔE<=8.0',
                'passed'   => $r3Pass,
                'details'  => [
                    sprintf('Python: S=[%.3f..%.3f], H=[%.1f°..%.1f°], garment max ΔE=%.2f', $pyEval['min_s'], $pyEval['max_s'], $pyEval['min_h'], $pyEval['max_h'], $pyEval['max_de']),
                    sprintf('PHP/GD: S=[%.3f..%.3f], H=[%.1f°..%.1f°], garment max ΔE=%.2f', $phpEval['min_s'], $phpEval['max_s'], $phpEval['min_h'], $phpEval['max_h'], $phpEval['max_de']),
                ],
            ];
            $rows[] = [
                'id'       => 'KPI R4',
                'name'     => 'Scratch/Crease/Stain/Glare & Trim',
                'measured' => sprintf('py: %.1f%% trim=%s | php: %.1f%% trim=%s', $pyEval['defect_pct'], $pyEval['border_trim'] ? 'yes' : 'no', $phpEval['defect_pct'], $phpEval['border_trim'] ? 'yes' : 'no'),
                'target'   => '>=95.0% defect+glare removal & auto-trim',
                'passed'   => $r4Pass,
                'details'  => [
                    sprintf('Python: %.2f%% (%d->%d px), border_trimmed=%s (%dx%d from %dx%d)', $pyEval['defect_pct'], $pyEval['defect_tot'], $pyEval['defect_rem'], $pyEval['border_trim'] ? 'yes' : 'no', $pyEval['out_w'], $pyEval['out_h'], $glareBorderFix['outer_width'], $glareBorderFix['outer_height']),
                    sprintf('PHP/GD: %.2f%% (%d->%d px), border_trimmed=%s (%dx%d from %dx%d)', $phpEval['defect_pct'], $phpEval['defect_tot'], $phpEval['defect_rem'], $phpEval['border_trim'] ? 'yes' : 'no', $phpEval['out_w'], $phpEval['out_h'], $glareBorderFix['outer_width'], $glareBorderFix['outer_height']),
                ],
            ];
            $rows[] = [
                'id'       => 'KPI R5',
                'name'     => 'All-Faces Parity Gate (8 People)',
                'measured' => sprintf('py=%d/%d faces, php=%d/%d faces', $pyEval['faces_ok'], $pyEval['faces_tot'], $phpEval['faces_ok'], $phpEval['faces_tot']),
                'target'   => '8/8 faces pass R1-R3 on both engines',
                'passed'   => $r5Pass,
                'details'  => array_merge(
                    array_map(static fn(string $d): string => '[PY] ' . $d, $pyEval['face_details']),
                    array_map(static fn(string $d): string => '[PHP] ' . $d, $phpEval['face_details'])
                ),
            ];
            $rows[] = [
                'id'       => 'KPI R6',
                'name'     => 'Hybrid Python/PHP Execution Budget',
                'measured' => sprintf('py=%.2fs php=%.2fs peak=%.1fMB parity=%s', $pyEval['elapsed_max'], $phpEval['elapsed_max'], $rqPeakMb, ($pyEval['all_r1_r5_ok'] && $phpEval['all_r1_r5_ok']) ? 'YES' : 'NO'),
                'target'   => 'py<=12s, php<=12s, <=192MB, parity=YES',
                'passed'   => $r6Pass,
                'details'  => [
                    sprintf('Python (%s): 8p=%.2fs, bordered=%.2fs', $pyEval['tier_g'], $pyEval['elapsed_g'], $pyEval['elapsed_b']),
                    sprintf('PHP/GD (%s): 8p=%.2fs, bordered=%.2fs, peak=%.2fMB', $phpEval['tier_g'], $phpEval['elapsed_g'], $phpEval['elapsed_b'], $rqPeakMb),
                ],
            ];
        }

        // =====================================================================
        // KPI G1..G6: 6 Group Image-to-Video KPIs (7-Person + 2-Person Couple x 4 Presets)
        // =====================================================================
        $sevenFix = $this->buildSevenPersonGroupVideoFixture();
        $groupPresets = ['group_warm_smiles', 'group_joyful_laugh', 'group_loving_gaze', 'group_lean_celebrate'];

        $g1AllPass = true;
        $g2AllPass = true;
        $g3AllPass = true;
        $g4AllPass = true;
        $g5AllPass = true;

        $g1WorstDelta = 999.0;
        $g1WorstRatio = 1.0;
        $g2WorstSsim = 1.0;
        $g2WorstHeadwearSsim = 1.0;
        $g2WorstShift = 0.0;
        $g3WorstLapRatio = 0.0;
        $g3DissolveDetected = false;
        $g3TotalFadeStages = 0;
        $g4MinStepSec = 999.0;
        $g4MaxStepSec = 0.0;
        $g4MinStdDevFrames = 999.0;
        $g5MinCrownRetention = 1.0;
        $g5MinCrownTopNorm = 1.0;
        $g5FilterExprOk = true;
        $g6MaxRenderSec = 0.0;
        $g6AllCodecOk = true;
        $g6MinFps = 999.0;

        /** @var list<string> $g1Details */
        $g1Details = [];
        /** @var list<string> $g2Details */
        $g2Details = [];
        /** @var list<string> $g3Details */
        $g3Details = [];
        /** @var list<string> $g4Details */
        $g4Details = [];
        /** @var list<string> $g5Details */
        $g5Details = [];
        /** @var list<string> $g6Details */
        $g6Details = [];

        // Verify headroom formula contract directly (highest face ymin=0.14 -> 0.0000; synthetic ymin=0.26 -> 0.0800)
        $expectedHeadroom7 = LivingMotionVideoService::computeHeadroomSafeZoompanY($sevenFix['face_boxes'], 1.05);
        $expectedHeadroomCouple = LivingMotionVideoService::computeHeadroomSafeZoompanY($coupleFixture['face_boxes'], 1.05);
        $syntheticHeadroom = LivingMotionVideoService::computeHeadroomSafeZoompanY([['x' => 0.30, 'y' => 0.26, 'w' => 0.16, 'h' => 0.24]], 1.05);
        $headroomFormulaOk = abs($expectedHeadroom7['highest_face_y'] - 0.14) < 0.001
            && abs($expectedHeadroom7['headroom_top'] - 0.0) < 0.001
            && abs($syntheticHeadroom['headroom_top'] - 0.08) < 0.001;
        if (!$headroomFormulaOk) {
            $g5AllPass = false;
        }
        $g5Details[] = sprintf(
            'Formula check: 7p ymin=%.4f->top=%.4f expr=%s | synth ymin=0.26->top=%.4f',
            $expectedHeadroom7['highest_face_y'],
            $expectedHeadroom7['headroom_top'],
            $expectedHeadroom7['expr'],
            $syntheticHeadroom['headroom_top']
        );

        // Precompute source colourful headwear pixels count in top strip y=0.02..0.14 on 7-person normalised base
        $sevenNorm = $motionSvc->normaliseSourceImage($sevenFix['jpeg'], true);
        $sevenBaseRef = @imagecreatefromstring($sevenNorm['jpeg']);
        $srcHeadwearChromaPx = 0;
        $srcLapVar7 = 1.0;
        if ($sevenBaseRef instanceof GdImage) {
            $sw7 = imagesx($sevenBaseRef);
            $sh7 = imagesy($sevenBaseRef);
            $strip = $sevenFix['headwear_strip'];
            for ($py = $strip['y']; $py < min($sh7, $strip['y'] + $strip['h']); $py++) {
                for ($px = 0; $px < $sw7; $px++) {
                    $rgb = (int)imagecolorat($sevenBaseRef, $px, $py);
                    $hsv = self::rgbToHsv(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                    if ($hsv['s'] >= 0.35 && $hsv['v'] >= 0.25) {
                        $srcHeadwearChromaPx++;
                    }
                }
            }
            $interiorRoi7 = ['x' => 8, 'y' => 8, 'w' => max(16, $sw7 - 16), 'h' => max(16, $sh7 - 72)];
            $srcLapVar7 = max(1.0, self::computeLaplacianVariance($sevenBaseRef, $interiorRoi7));
            imagedestroy($sevenBaseRef);
        }

        // Preset parity & distinct per-tile prompt tones check for G6
        $presetsExistOk = true;
        $promptTones = [];
        foreach ($groupPresets as $gpKey) {
            if (!isset(LivingMotionVideoService::PRESETS[$gpKey]) || !in_array($gpKey, LivingMotionVideoService::GROUP_ACTION_PRESETS, true)) {
                $presetsExistOk = false;
            }
            $promptTones[$gpKey] = LivingMotionVideoService::buildGroupTilePromptTone($gpKey, 0, 7);
        }
        $uniquePromptCount = count(array_unique(array_values($promptTones)));
        $leanLeftTone = LivingMotionVideoService::buildGroupTilePromptTone('group_lean_celebrate', 0, 7);
        $leanRightTone = LivingMotionVideoService::buildGroupTilePromptTone('group_lean_celebrate', 6, 7);
        $distinctPromptsOk = ($uniquePromptCount === count($groupPresets)) && ($leanLeftTone !== $leanRightTone);

        $perPresetPassMap = [];

        foreach ($groupPresets as $pIdx => $presetKey) {
            $presetG1Ok = true;
            $presetG2Ok = true;
            $presetG3Ok = true;
            $presetG4Ok = true;
            $presetG5Ok = true;

            // --- A) 7-Person Full-Width + Children + Tall Headwear Group Fixture ---
            $tg0 = microtime(true);
            $res7 = $motionSvc->startGeneration($pdo, 'kpi_g7_' . $pIdx, 'KPIFAM', [
                'image_source'     => 'data:image/jpeg;base64,' . base64_encode($sevenFix['jpeg']),
                'motion_preset'    => $presetKey,
                'group_photo'      => true,
                'face_boxes'       => $sevenFix['face_boxes'],
                'cinematic_polish' => true,
                'output_format'    => 'portrait',
                'force_regenerate' => true,
            ]);
            $elapsed7 = microtime(true) - $tg0;
            $this->trackGeneratedUrls($res7);
            $filter7 = $motionSvc->getLastFilterComplex();
            $g6MaxRenderSec = max($g6MaxRenderSec, $elapsed7);

            // Inspect compiled 7-person MP4 codec/fps/faststart
            $mp4Rel7 = (string)($res7['video_url'] ?? '');
            $mp4Abs7 = str_starts_with($mp4Rel7, '/public/') ? (self::ROOT_DIR . $mp4Rel7) : '';
            $probe7 = self::inspectMp4($mp4Abs7);
            $codec7Ok = $probe7['ok']
                && $probe7['codec_name'] === 'h264'
                && stripos($probe7['profile'], 'main') !== false
                && $probe7['level'] <= 31
                && $probe7['pix_fmt'] === 'yuv420p'
                && $probe7['fps'] >= 29.0
                && $probe7['faststart'];
            if (!$codec7Ok) {
                $g6AllCodecOk = false;
            }
            if ($probe7['fps'] > 0.0) {
                $g6MinFps = min($g6MinFps, $probe7['fps']);
            } else {
                $g6MinFps = 0.0;
            }

            // Load pre-zoompan frames for 7-person run
            $framesRaw7 = is_array($res7['pre_zoompan_frames'] ?? null) ? $res7['pre_zoompan_frames'] : [];
            /** @var list<GdImage> $imgs7 */
            $imgs7 = [];
            foreach ($framesRaw7 as $fRef) {
                if (is_string($fRef)) {
                    $imTmp = $this->loadImageFromOutput($fRef);
                    if ($imTmp instanceof GdImage) {
                        $imgs7[] = $imTmp;
                    }
                }
            }
            $facesUsed7 = is_array($res7['face_boxes_used'] ?? null) && $res7['face_boxes_used'] !== []
                ? $res7['face_boxes_used']
                : $sevenFix['face_boxes'];
            $tilesUsed7 = (int)($res7['face_tiles_used'] ?? 0);

            $deltas7 = [];
            $waveDeltaMatrix7 = [];
            $minBgSsim7 = 1.0;
            $minHwSsim7 = 1.0;
            $maxShift7 = 0.0;

            if (count($imgs7) >= 2) {
                $base7 = $imgs7[0];
                $waves7 = array_slice($imgs7, 1);
                $iw7 = imagesx($base7);
                $ih7 = imagesy($base7);

                foreach ($facesUsed7 as $fIdx => $box) {
                    $fx = (float)$box['x'] * $iw7;
                    $fy = (float)$box['y'] * $ih7;
                    $fw = (float)$box['w'] * $iw7;
                    $fh = (float)$box['h'] * $ih7;
                    $mcRoi = [
                        'x' => (int)round($fx + 0.15 * $fw),
                        'y' => (int)round($fy + 0.42 * $fh),
                        'w' => max(8, (int)round(0.70 * $fw)),
                        'h' => max(8, (int)round(0.46 * $fh)),
                    ];
                    $bestD = 0.0;
                    $waveRow = [];
                    foreach ($waves7 as $wImg) {
                        $d = self::computeMeanLuminanceDelta($base7, $wImg, $mcRoi);
                        $waveRow[] = $d;
                        if ($d > $bestD) {
                            $bestD = $d;
                        }
                    }
                    $deltas7[] = round($bestD, 3);
                    $waveDeltaMatrix7[$fIdx] = $waveRow;
                }

                // Evaluate G2: test bg+headwear SSIM across early/mid/late waves + mid-crossfade blend,
                // and test face-centroid shift across ALL 7 faces at each face's own peak wave frame + mid-crossfade blend.
                $nWaves7 = count($waves7);
                $ssimWaveIndices = array_values(array_unique([0, (int)floor($nWaves7 / 2), max(0, $nWaves7 - 1)]));
                foreach ($ssimWaveIndices as $wIdx) {
                    $wImg = $waves7[$wIdx];
                    $midBlend = self::blendMidCrossfade($base7, $wImg);
                    foreach ([$wImg, $midBlend] as $cand) {
                        $bgSsim = self::computeGroupBackgroundAndHeadwearSsim($base7, $cand, $facesUsed7);
                        $minBgSsim7 = min($minBgSsim7, $bgSsim);
                        $hwSsim = self::computeWindowedSsim($base7, $cand, $sevenFix['headwear_strip'], null, 8, 6);
                        $minHwSsim7 = min($minHwSsim7, $hwSsim);
                    }
                    imagedestroy($midBlend);
                }
                foreach ($facesUsed7 as $fIdx => $box) {
                    $peakSlotIdx = 0;
                    $bestVal = -1.0;
                    foreach ($waveDeltaMatrix7[$fIdx] ?? [] as $wSlot => $val) {
                        if ($val > $bestVal) {
                            $bestVal = $val;
                            $peakSlotIdx = $wSlot;
                        }
                    }
                    $peakIm = $waves7[$peakSlotIdx] ?? $waves7[0];
                    $shPeak = self::computeFaceCentroidShiftPct($base7, $peakIm, $box);
                    $maxShift7 = max($maxShift7, $shPeak['max_shift_pct']);
                }
            } else {
                $minBgSsim7 = 0.0;
                $minHwSsim7 = 0.0;
                $maxShift7 = 100.0;
            }
            foreach ($imgs7 as $imTmp) {
                imagedestroy($imTmp);
            }

            $minD7 = $deltas7 !== [] ? min($deltas7) : 0.0;
            $maxD7 = $deltas7 !== [] ? max($deltas7) : 0.0;
            $ratio7 = $maxD7 > 1e-6 ? ($minD7 / $maxD7) : 0.0;
            if ($tilesUsed7 !== 7 || count($deltas7) !== 7 || $minD7 < 4.5 || $ratio7 < 0.50) {
                $presetG1Ok = false;
            }
            if ($minBgSsim7 < 0.985 || $minHwSsim7 < 0.985 || $maxShift7 > 2.5) {
                $presetG2Ok = false;
            }

            // G3: Silky alpha transitions only (xfade=transition=fade, zero dissolve, mid-transition Laplacian <= 1.15x)
            $xfades7 = self::parseXfadeTransitions($filter7);
            $hasDissolve7 = (bool)preg_match('/transition\s*=\s*dissolve/i', $filter7);
            $allFade7 = $xfades7 !== [];
            foreach ($xfades7 as $xf) {
                if ($xf['transition'] !== 'fade') {
                    $allFade7 = false;
                }
            }
            $g3TotalFadeStages += count($xfades7);
            if ($hasDissolve7) {
                $g3DissolveDetected = true;
            }
            $maxLapRatio7 = 0.0;
            $sampledMidCount = 0;
            $sampleXfadeIndices = [];
            if (count($xfades7) >= 4) {
                $sampleXfadeIndices = [0, 2, 4, count($xfades7) - 1];
            } else {
                $sampleXfadeIndices = array_keys($xfades7);
            }
            foreach ($sampleXfadeIndices as $xfIdx) {
                if (!isset($xfades7[$xfIdx])) {
                    continue;
                }
                $midTs = $xfades7[$xfIdx]['offset'] + ($xfades7[$xfIdx]['duration'] * 0.5);
                $midFrame = self::decodeMp4FrameAtTimestamp($mp4Abs7, $midTs);
                if ($midFrame instanceof GdImage) {
                    $mw = imagesx($midFrame);
                    $mh = imagesy($midFrame);
                    $midLap = self::computeLaplacianVariance($midFrame, ['x' => 8, 'y' => 8, 'w' => max(16, $mw - 16), 'h' => max(16, $mh - 72)]);
                    $lapRatio = $midLap / $srcLapVar7;
                    $maxLapRatio7 = max($maxLapRatio7, $lapRatio);
                    $sampledMidCount++;
                    imagedestroy($midFrame);
                }
            }
            if (!$allFade7 || $hasDissolve7 || $sampledMidCount === 0 || $maxLapRatio7 > 1.15) {
                $presetG3Ok = false;
            }
            $g3WorstLapRatio = max($g3WorstLapRatio, $maxLapRatio7);

            // G4: Staggered natural motion (offsets spacing in [0.15, 0.40] AND 30fps peak-motion frame std_dev >= 4.0)
            $stagger7 = is_array($res7['stagger_offsets_sec'] ?? null) ? array_values(array_map('floatval', $res7['stagger_offsets_sec'])) : [];
            $staggerSpacing7Ok = count($stagger7) === 7;
            for ($si = 1; $si < count($stagger7); $si++) {
                $step = round($stagger7[$si] - $stagger7[$si - 1], 4);
                $g4MinStepSec = min($g4MinStepSec, $step);
                $g4MaxStepSec = max($g4MaxStepSec, $step);
                if ($step < 0.1499 || $step > 0.4001) {
                    $staggerSpacing7Ok = false;
                }
            }
            // Map each subject's empirically measured peak wave slot onto the exact 30fps xfade timeline
            /** @var list<float> $peakFrames7 */
            $peakFrames7 = [];
            $fpsTimeline = 30.0;
            foreach ($waveDeltaMatrix7 as $waveRow) {
                $bestSlot = 0;
                $bestVal = -1.0;
                foreach ($waveRow as $wSlot => $val) {
                    if ($val > $bestVal) {
                        $bestVal = $val;
                        $bestSlot = $wSlot;
                    }
                }
                // Input index ($bestSlot + 1) fades in at $xfades7[$bestSlot]['offset'] and fades out at $xfades7[$bestSlot + 1]['offset']
                if (isset($xfades7[$bestSlot])) {
                    $tStart = $xfades7[$bestSlot]['offset'] + $xfades7[$bestSlot]['duration'];
                    $tEnd = isset($xfades7[$bestSlot + 1]) ? $xfades7[$bestSlot + 1]['offset'] : ($tStart + 0.30);
                    $tCenter = ($tStart + $tEnd) * 0.5;
                } else {
                    $tCenter = ($bestSlot + 1) * 0.55;
                }
                $peakFrames7[] = round($tCenter * $fpsTimeline, 2);
            }
            $stdDev7 = self::computeStdDev($peakFrames7);
            $g4MinStdDevFrames = min($g4MinStdDevFrames, $stdDev7);
            if (!$staggerSpacing7Ok || count($peakFrames7) !== 7 || $stdDev7 < 4.0) {
                $presetG4Ok = false;
            }

            // G5: Headroom-safe zoompan (filter expression + decoded peak-zoom frame preserves top headwear strip y=0.02..0.14)
            $hasHeadroomExpr7 = str_contains($filter7, $expectedHeadroom7['expr']);
            if (!$hasHeadroomExpr7) {
                $g5FilterExprOk = false;
                $presetG5Ok = false;
            }
            $peakZoomIm = self::decodeMp4FrameAtTimestamp($mp4Abs7, 5.05);
            $crownRetention = 0.0;
            $crownTopNorm = 0.0;
            if ($peakZoomIm instanceof GdImage) {
                $pw = imagesx($peakZoomIm);
                $ph = imagesy($peakZoomIm);
                $stripY0 = (int)round(0.02 * $ph);
                $stripY1 = min($ph, (int)round(0.145 * $ph));
                $chromaPx = 0;
                $firstCrownRow = $ph;
                for ($py = 0; $py < $stripY1; $py++) {
                    $rowChroma = 0;
                    for ($px = 0; $px < $pw; $px++) {
                        $rgb = (int)imagecolorat($peakZoomIm, $px, $py);
                        $hsv = self::rgbToHsv(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                        if ($hsv['s'] >= 0.35 && $hsv['v'] >= 0.25) {
                            $rowChroma++;
                            if ($py >= $stripY0) {
                                $chromaPx++;
                            }
                        }
                    }
                    if ($rowChroma >= 24 && $py < $firstCrownRow) {
                        $firstCrownRow = $py;
                    }
                }
                $crownRetention = $srcHeadwearChromaPx > 0 ? ($chromaPx / $srcHeadwearChromaPx) : 0.0;
                $crownTopNorm = $firstCrownRow < $ph ? ($firstCrownRow / max(1, $ph)) : 0.0;
                imagedestroy($peakZoomIm);
            }
            $g5MinCrownRetention = min($g5MinCrownRetention, $crownRetention);
            $g5MinCrownTopNorm = min($g5MinCrownTopNorm, $crownTopNorm);
            if ($crownRetention < 0.70 || $crownTopNorm < 0.015) {
                $presetG5Ok = false;
            }

            // --- B) Existing 2-Person Close-Up Couple Fixture across all 4 Group Action Presets ---
            $res2 = $motionSvc->startGeneration($pdo, 'kpi_g2_' . $pIdx, 'KPIFAM', [
                'image_source'     => 'data:image/jpeg;base64,' . base64_encode($coupleFixture['jpeg']),
                'motion_preset'    => $presetKey,
                'group_photo'      => true,
                'face_boxes'       => $coupleFixture['face_boxes'],
                'cinematic_polish' => true,
                'output_format'    => 'portrait',
                'force_regenerate' => true,
            ]);
            $this->trackGeneratedUrls($res2);
            $filter2 = $motionSvc->getLastFilterComplex();

            $framesRaw2 = is_array($res2['pre_zoompan_frames'] ?? null) ? $res2['pre_zoompan_frames'] : [];
            /** @var list<GdImage> $imgs2 */
            $imgs2 = [];
            foreach ($framesRaw2 as $fRef) {
                if (is_string($fRef)) {
                    $imTmp = $this->loadImageFromOutput($fRef);
                    if ($imTmp instanceof GdImage) {
                        $imgs2[] = $imTmp;
                    }
                }
            }
            $facesUsed2 = is_array($res2['face_boxes_used'] ?? null) && $res2['face_boxes_used'] !== []
                ? $res2['face_boxes_used']
                : $coupleFixture['face_boxes'];
            $tilesUsed2 = (int)($res2['face_tiles_used'] ?? 0);

            $deltas2 = [];
            $waveDeltaMatrix2 = [];
            $minBgSsim2 = 1.0;
            $maxShift2 = 0.0;

            if (count($imgs2) >= 2) {
                $base2 = $imgs2[0];
                $waves2 = array_slice($imgs2, 1);
                $iw2 = imagesx($base2);
                $ih2 = imagesy($base2);

                foreach ($facesUsed2 as $fIdx => $box) {
                    $fx = (float)$box['x'] * $iw2;
                    $fy = (float)$box['y'] * $ih2;
                    $fw = (float)$box['w'] * $iw2;
                    $fh = (float)$box['h'] * $ih2;
                    $mcRoi = [
                        'x' => (int)round($fx + 0.15 * $fw),
                        'y' => (int)round($fy + 0.42 * $fh),
                        'w' => max(8, (int)round(0.70 * $fw)),
                        'h' => max(8, (int)round(0.46 * $fh)),
                    ];
                    $bestD = 0.0;
                    $waveRow = [];
                    foreach ($waves2 as $wImg) {
                        $d = self::computeMeanLuminanceDelta($base2, $wImg, $mcRoi);
                        $waveRow[] = $d;
                        if ($d > $bestD) {
                            $bestD = $d;
                        }
                    }
                    $deltas2[] = round($bestD, 3);
                    $waveDeltaMatrix2[$fIdx] = $waveRow;
                }

                $nWaves2 = count($waves2);
                $ssim2Indices = array_values(array_unique([0, max(0, $nWaves2 - 1)]));
                foreach ($ssim2Indices as $wIdx) {
                    $wImg = $waves2[$wIdx];
                    $bgSsim = self::computeGroupBackgroundAndHeadwearSsim($base2, $wImg, $facesUsed2);
                    $minBgSsim2 = min($minBgSsim2, $bgSsim);
                }
                foreach ($facesUsed2 as $fIdx => $box) {
                    $peakSlotIdx = 0;
                    $bestVal = -1.0;
                    foreach ($waveDeltaMatrix2[$fIdx] ?? [] as $wSlot => $val) {
                        if ($val > $bestVal) {
                            $bestVal = $val;
                            $peakSlotIdx = $wSlot;
                        }
                    }
                    $peakIm = $waves2[$peakSlotIdx] ?? $waves2[0];
                    $sh = self::computeFaceCentroidShiftPct($base2, $peakIm, $box);
                    $maxShift2 = max($maxShift2, $sh['max_shift_pct']);
                }
            } else {
                $minBgSsim2 = 0.0;
                $maxShift2 = 100.0;
            }
            foreach ($imgs2 as $imTmp) {
                imagedestroy($imTmp);
            }

            $minD2 = $deltas2 !== [] ? min($deltas2) : 0.0;
            $maxD2 = $deltas2 !== [] ? max($deltas2) : 0.0;
            $ratio2 = $maxD2 > 1e-6 ? ($minD2 / $maxD2) : 0.0;
            if ($tilesUsed2 !== 2 || count($deltas2) !== 2 || $minD2 < 4.5 || $ratio2 < 0.50) {
                $presetG1Ok = false;
            }
            if ($minBgSsim2 < 0.985 || $maxShift2 > 2.5) {
                $presetG2Ok = false;
            }

            // Couple G3 / G4 / G5 checks
            $xfades2 = self::parseXfadeTransitions($filter2);
            $hasDissolve2 = (bool)preg_match('/transition\s*=\s*dissolve/i', $filter2);
            if ($xfades2 === [] || $hasDissolve2) {
                $presetG3Ok = false;
                if ($hasDissolve2) {
                    $g3DissolveDetected = true;
                }
            }
            $stagger2 = is_array($res2['stagger_offsets_sec'] ?? null) ? array_values(array_map('floatval', $res2['stagger_offsets_sec'])) : [];
            $stagger2Ok = count($stagger2) === 2 && ($stagger2[1] - $stagger2[0]) >= 0.1499 && ($stagger2[1] - $stagger2[0]) <= 0.4001;
            if (count($stagger2) === 2) {
                $step2 = round($stagger2[1] - $stagger2[0], 4);
                $g4MinStepSec = min($g4MinStepSec, $step2);
                $g4MaxStepSec = max($g4MaxStepSec, $step2);
            }
            /** @var list<float> $peakFrames2 */
            $peakFrames2 = [];
            foreach ($waveDeltaMatrix2 as $waveRow) {
                $bestSlot = 0;
                $bestVal = -1.0;
                foreach ($waveRow as $wSlot => $val) {
                    if ($val > $bestVal) {
                        $bestVal = $val;
                        $bestSlot = $wSlot;
                    }
                }
                if (isset($xfades2[$bestSlot])) {
                    $tStart = $xfades2[$bestSlot]['offset'] + $xfades2[$bestSlot]['duration'];
                    $tEnd = isset($xfades2[$bestSlot + 1]) ? $xfades2[$bestSlot + 1]['offset'] : ($tStart + 0.30);
                    $tCenter = ($tStart + $tEnd) * 0.5;
                } else {
                    $tCenter = ($bestSlot + 1) * 0.70;
                }
                $peakFrames2[] = round($tCenter * $fpsTimeline, 2);
            }
            $stdDev2 = self::computeStdDev($peakFrames2);
            $g4MinStdDevFrames = min($g4MinStdDevFrames, $stdDev2);
            if (!$stagger2Ok || count($peakFrames2) !== 2 || $stdDev2 < 4.0) {
                $presetG4Ok = false;
            }

            if (!str_contains($filter2, $expectedHeadroomCouple['expr'])) {
                $g5FilterExprOk = false;
                $presetG5Ok = false;
            }

            // Aggregate worst-case metrics across all 4 presets
            $g1WorstDelta = min($g1WorstDelta, $minD7, $minD2);
            $g1WorstRatio = min($g1WorstRatio, $ratio7, $ratio2);
            $g2WorstSsim = min($g2WorstSsim, $minBgSsim7, $minBgSsim2);
            $g2WorstHeadwearSsim = min($g2WorstHeadwearSsim, $minHwSsim7);
            $g2WorstShift = max($g2WorstShift, $maxShift7, $maxShift2);

            $g1AllPass = $g1AllPass && $presetG1Ok;
            $g2AllPass = $g2AllPass && $presetG2Ok;
            $g3AllPass = $g3AllPass && $presetG3Ok;
            $g4AllPass = $g4AllPass && $presetG4Ok;
            $g5AllPass = $g5AllPass && $presetG5Ok;

            $perPresetPassMap[$presetKey] = $presetG1Ok && $presetG2Ok && $presetG3Ok && $presetG4Ok && $presetG5Ok && $codec7Ok;

            $g1Details[] = sprintf(
                '%s: 7p minΔY=%.2f ratio=%.2f [%s] | 2p minΔY=%.2f ratio=%.2f [%s]',
                $presetKey,
                $minD7,
                $ratio7,
                implode(', ', $deltas7),
                $minD2,
                $ratio2,
                implode(', ', $deltas2)
            );
            $g2Details[] = sprintf(
                '%s: 7p bgSSIM=%.4f hwSSIM=%.4f shift=%.2f%% | 2p bgSSIM=%.4f shift=%.2f%%',
                $presetKey,
                $minBgSsim7,
                $minHwSsim7,
                $maxShift7,
                $minBgSsim2,
                $maxShift2
            );
            $g3Details[] = sprintf(
                '%s: fadeStages=%d dissolve=%s midLapRatio=%.3fx (sampled=%d)',
                $presetKey,
                count($xfades7),
                ($hasDissolve7 || $hasDissolve2) ? 'YES' : 'no',
                $maxLapRatio7,
                $sampledMidCount
            );
            $g4Details[] = sprintf(
                '%s: 7p stagger=[%s] peakFrames=[%s] std=%.1ff | 2p std=%.1ff',
                $presetKey,
                implode(',', $stagger7),
                implode(',', $peakFrames7),
                $stdDev7,
                $stdDev2
            );
            $g5Details[] = sprintf(
                '%s: exprMatch=%s crownRetention=%.1f%% crownTopY=%.3f',
                $presetKey,
                $hasHeadroomExpr7 ? 'yes' : 'NO',
                $crownRetention * 100.0,
                $crownTopNorm
            );
            $g6Details[] = sprintf(
                '%s: render=%.2fs %s/%s/L%d/%s/%.0ffps/faststart=%s g1-g5=%s',
                $presetKey,
                $elapsed7,
                $probe7['codec_name'],
                $probe7['profile'],
                $probe7['level'],
                $probe7['pix_fmt'],
                $probe7['fps'],
                $probe7['faststart'] ? 'yes' : 'no',
                $perPresetPassMap[$presetKey] ? 'PASS' : 'FAIL'
            );
        }

        $g6PeakMb = memory_get_peak_usage(true) / (1024 * 1024);
        $all4PresetsPassG1G5 = !in_array(false, $perPresetPassMap, true) && count($perPresetPassMap) === 4;
        $g6Pass = $presetsExistOk
            && $distinctPromptsOk
            && $all4PresetsPassG1G5
            && $g6AllCodecOk
            && ($g6MaxRenderSec <= 20.0)
            && ($g6PeakMb <= 192.0);

        $rows[] = [
            'id'       => 'KPI G1',
            'name'     => '100% Subject Participation (7p+2p)',
            'measured' => sprintf('min ΔY=%.2f, ratio=%.2f (7p+2p x 4 presets)', $g1WorstDelta, $g1WorstRatio),
            'target'   => 'all 7+2 faces ΔY>=4.5 & ratio>=0.50 (4 presets)',
            'passed'   => $g1AllPass,
            'details'  => $g1Details,
        ];
        $rows[] = [
            'id'       => 'KPI G2',
            'name'     => 'Zero Headwear/Background Ghosting',
            'measured' => sprintf('bg=%.4f hw=%.4f shift=%.2f%%', $g2WorstSsim, $g2WorstHeadwearSsim, $g2WorstShift),
            'target'   => 'bg+headwear SSIM>=0.985, shift<=2.5%',
            'passed'   => $g2AllPass,
            'details'  => $g2Details,
        ];
        $rows[] = [
            'id'       => 'KPI G3',
            'name'     => 'Silky Alpha Transitions Only',
            'measured' => sprintf('fade=%d dissolve=%s lap=%.3fx', $g3TotalFadeStages, $g3DissolveDetected ? 'YES' : 'no', $g3WorstLapRatio),
            'target'   => 'xfade=fade only, mid-trans Lap<=1.15x',
            'passed'   => $g3AllPass,
            'details'  => $g3Details,
        ];
        $rows[] = [
            'id'       => 'KPI G4',
            'name'     => 'Staggered Natural Motion (30fps)',
            'measured' => sprintf('step=%.2f..%.2fs, peak std=%.1f frames', $g4MinStepSec, $g4MaxStepSec, $g4MinStdDevFrames),
            'target'   => 'step in [0.15,0.40]s & std_dev>=4.0 frames',
            'passed'   => $g4AllPass,
            'details'  => $g4Details,
        ];
        $rows[] = [
            'id'       => 'KPI G5',
            'name'     => 'Headroom-Safe Zoompan (Headwear)',
            'measured' => sprintf('expr=%s crown=%.0f%% topY=%.3f', $g5FilterExprOk ? 'OK' : 'FAIL', $g5MinCrownRetention * 100.0, $g5MinCrownTopNorm),
            'target'   => 'ymin-0.18 y=expr & top y=0.02..0.14 uncropped',
            'passed'   => $g5AllPass,
            'details'  => $g5Details,
        ];
        $rows[] = [
            'id'       => 'KPI G6',
            'name'     => 'Group Preset Parity & Budget',
            'measured' => sprintf('4/4 tones=%d max=%.2fs peak=%.1fMB %.0ffps', $uniquePromptCount, $g6MaxRenderSec, $g6PeakMb, $g6MinFps),
            'target'   => '4 presets distinct, <=20s, <=192MB, 30fps H264',
            'passed'   => $g6Pass,
            'details'  => array_merge(
                [sprintf('Presets in PRESETS=%s, distinct tones=%d/4, lean L!=R=%s, peakRAM=%.2fMB', $presetsExistOk ? 'yes' : 'NO', $uniquePromptCount, ($leanLeftTone !== $leanRightTone) ? 'yes' : 'NO', $g6PeakMb)],
                $g6Details
            ),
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
    $restoreQualityPassCount = 0;
    $restoreTotalCount = 0;
    $groupVideoPassCount = 0;
    $groupVideoTotalCount = 0;
    foreach ($rows as $row) {
        $status = $row['passed'] ? 'PASS' : 'FAIL';
        if (str_starts_with($row['id'], 'KPI R')) {
            $restoreTotalCount++;
        } elseif (str_starts_with($row['id'], 'KPI G')) {
            $groupVideoTotalCount++;
        }
        if ($row['passed']) {
            $passCount++;
            if (in_array($row['id'], ['KPI 1', 'KPI 2', 'KPI 3', 'KPI 4', 'KPI 5'], true)) {
                $corePassCount++;
            } elseif (str_starts_with($row['id'], 'KPI R')) {
                $restoreQualityPassCount++;
            } elseif (str_starts_with($row['id'], 'KPI G')) {
                $groupVideoPassCount++;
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
    printf(
        "SUMMARY: %d/%d KPIs PASS (Core KPIs 1-5: %d/5 | Heritage Quality R1-R6: %d/%d | Group Video G1-G6: %d/%d)\n\n",
        $passCount,
        count($rows),
        $corePassCount,
        $restoreQualityPassCount,
        $restoreTotalCount,
        $groupVideoPassCount,
        $groupVideoTotalCount
    );

    foreach ($rows as $row) {
        echo sprintf("[%s] %s — %s\n", $row['passed'] ? 'PASS' : 'FAIL', $row['id'], $row['name']);
        echo sprintf("  Measured: %s\n", $row['measured']);
        echo sprintf("  Target:   %s\n", $row['target']);
        foreach ($row['details'] as $detail) {
            echo "  - {$detail}\n";
        }
    }

    if ($strictAll7) {
        exit(($passCount === count($rows)) ? 0 : 1);
    }
    exit(($corePassCount === 5 && $restoreQualityPassCount === 6 && $groupVideoPassCount === 6) ? 0 : 1);
} finally {
    $harness->cleanup();
}
