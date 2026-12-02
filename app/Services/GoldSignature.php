<?php

namespace App\Services;

use App\Services\Uploads\UploadStorage;
use Illuminate\Support\Facades\Storage;

/**
 * A signature, re-drawn in gold and thickened.
 *
 * The rule is that a Principal's signature appears in gold, bold, everywhere,
 * report cards, ID cards, certificates, previews, on screen and in print. That
 * cannot be done with CSS. A signature is a PNG of near-black strokes on
 * transparency, and:
 *
 *   - `filter: sepia() hue-rotate()` approximates a colour rather than setting
 *     one, and lands somewhere different for every source image;
 *   - dompdf ignores CSS filters entirely, so the printed card would come out
 *     black while the screen preview showed gold, exactly the preview/output
 *     drift this project keeps eliminating;
 *   - `font-weight` means nothing to an image.
 *
 * So the pixels are rewritten instead. The alpha channel IS the signature,
 * where the pen went, and everything else is thrown away: every visible pixel
 * becomes the same gold, whatever colour it was drawn in. That is also what
 * makes the rule enforceable rather than aspirational: a signature drawn in
 * blue, or scanned from blue ink, comes out gold like every other.
 *
 * "Bold" is a dilation of that alpha channel before recolouring, which
 * thickens every stroke the way a heavier nib would. Done on the alpha rather
 * than the colour so the stroke grows without developing a halo.
 *
 * EVERY SIGNATURE COMES OUT THE SAME WEIGHT. The ink is first scaled to one
 * standard height, then thickened just enough to reach one stroke width,
 * measured from the signature itself. A fixed two-pixel growth used to mean
 * very different things: the signature pad saves at the screen's pixel
 * density, so a Class Teacher signing on a phone (three times the pixels of
 * a laptop) came out barely thicker, and printed visibly thinner and lighter
 * than a Principal's signed on a laptop. Now a phone or a laptop, a fine pen
 * or a thick one, give the same bold line at the same size.
 *
 * The empty margin around the strokes is trimmed off as well, so the ink
 * fills the space a document gives a signature instead of floating small in
 * the middle of an upload's blank border.
 *
 * The same treatment, bold and trimmed, is what the Class Teacher's signature
 * gets on a report card, in DARK RED rather than gold (CLASS_TEACHER_RED):
 * see ownInkDataUriFor(). The two signers read apart at a glance, and every
 * teacher's signature is the same red whatever pen or screen they used.
 *
 * Results are cached on the public disk. The cache key includes the source
 * path, and registering a signature always writes a new random filename, so a
 * re-registered signature can never serve a stale gold copy.
 */
class GoldSignature
{
    /**
     * The one gold. Shared with the report card's accent so a card's
     * signature and its rules are the same colour.
     */
    public const GOLD = '#c8a34a';

    /** The Class Teacher's signature on a report card: dark red. */
    public const CLASS_TEACHER_RED = '#8b0000';

    /**
     * Bumped when the rendering changes, so existing cached files are
     * regenerated rather than served forever.
     */
    private const VERSION = 'v7';

    /**
     * The height the ink is scaled to before thickening, in pixels: enough
     * that a loop or a crossing stays crisp when the card is zoomed on a
     * phone, not only at its printed size.
     */
    private const INK_HEIGHT = 200;

    /** The widest a signature may be at that scale, for a very long one. */
    private const INK_MAX_WIDTH = 1000;

    /**
     * The stroke width every signature is thickened to, in pixels at
     * INK_HEIGHT: about one eighteenth of the signature's height, a confident
     * felt-tip line at the size a document prints it.
     */
    private const TARGET_STROKE = 11;

    /** The most a stroke grows on each side, however thin it started. */
    private const MAX_RADIUS = 8;

    /** Clear space around the scaled ink, so a stroke can grow into it. */
    private const MARGIN = 12;

    private const CACHE_DIRECTORY = 'signatures/gold';

    /**
     * Where the gold version of this signature lives, generating it if needed.
     *
     * Returns null when the source is missing or unreadable rather than
     * throwing: a document with an unsigned line is a document, and a report
     * card that 500s because a file went missing is not.
     */
    public function pathFor(string $sourcePath, bool $ownInk = false): ?string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($sourcePath)) {
            return null;
        }

        $cachePath = self::CACHE_DIRECTORY.'/'.self::VERSION.($ownInk ? '-ink' : '').'-'.hash('sha256', $sourcePath).'.png';

        if ($disk->exists($cachePath)) {
            return $cachePath;
        }

        $png = $this->render($disk->get($sourcePath), $ownInk);

        if ($png === null) {
            return null;
        }

        $disk->put($cachePath, $png);

        return $cachePath;
    }

    /**
     * Bold and trimmed, like the gold one, but in dark red: the Class
     * Teacher's signature on a report card (CLASS_TEACHER_RED). "Own ink" is
     * the name it had when it kept the teacher's pen colour; the names stay so
     * nothing that prints it has to change.
     */
    public function ownInkDataUriFor(string $sourcePath): ?string
    {
        $path = $this->pathFor($sourcePath, ownInk: true);

        return $path
            ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($path))
            : null;
    }

    public function ownInkAbsolutePathFor(string $sourcePath): ?string
    {
        $path = $this->pathFor($sourcePath, ownInk: true);

        return $path ? app(UploadStorage::class)->localPath('local', $path) : null;
    }

    /**
     * Inline, not a URL. The gold rendering is a second copy of a signature and
     * was kept on the public disk beside the original, so moving the original
     * to private storage without moving this would have left the exposure
     * exactly where it was, one directory across.
     */
    public function dataUriFor(string $sourcePath): ?string
    {
        $path = $this->pathFor($sourcePath);

        return $path
            ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($path))
            : null;
    }

    /**
     * Absolute local filesystem path, for dompdf views only.
     *
     * dompdf's `enable_remote` option is off, so it cannot fetch an address,
     * and a data URI would work but writes a base64 copy of the image into
     * every generated PDF. A local path costs nothing.
     */
    public function absolutePathFor(string $sourcePath): ?string
    {
        $path = $this->pathFor($sourcePath);

        // A real file from whichever disk holds it, see UploadStorage::localPath().
        return $path ? app(UploadStorage::class)->localPath('local', $path) : null;
    }

    /**
     * Recolour every visible pixel, thickening the strokes and trimming the
     * empty margin on the way.
     */
    private function render(string $binary, bool $ownInk = false): ?string
    {
        $source = @imagecreatefromstring($binary);

        if ($source === false) {
            return null;
        }

        $scaled = null;

        try {
            $width = imagesx($source);
            $height = imagesy($source);

            $opacity = $this->opacityMap($source, $width, $height);
            [$red, $green, $blue] = $this->rgb($ownInk ? self::CLASS_TEACHER_RED : self::GOLD);

            // 1. The ink alone, scaled to the standard height. Stray specks far
            // from the signature are left out of its box: counted in, a dot in
            // a corner made the signature a small blur in the middle.
            [$left, $top, $right, $bottom] = $this->signatureBounds($opacity, $width, $height);
            $inkWidth = $right - $left + 1;
            $inkHeight = $bottom - $top + 1;
            $scale = min(self::INK_HEIGHT / $inkHeight, self::INK_MAX_WIDTH / $inkWidth);
            $scaledWidth = max(1, (int) round($inkWidth * $scale)) + 2 * self::MARGIN;
            $scaledHeight = max(1, (int) round($inkHeight * $scale)) + 2 * self::MARGIN;

            $scaled = imagecreatetruecolor($scaledWidth, $scaledHeight);
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);
            imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
            imagecopyresampled(
                $scaled, $source,
                self::MARGIN, self::MARGIN, $left, $top,
                $scaledWidth - 2 * self::MARGIN, $scaledHeight - 2 * self::MARGIN, $inkWidth, $inkHeight,
            );

            // 2. Thickened to the one stroke width, measured from the ink.
            $scaledOpacity = $this->opacityMap($scaled, $scaledWidth, $scaledHeight);
            $radius = (int) max(0, min(self::MAX_RADIUS, round((self::TARGET_STROKE - $this->strokeWidth($scaledOpacity, $scaledWidth, $scaledHeight)) / 2)));
            $bold = $this->smooth($this->dilateRound($scaledOpacity, $scaledWidth, $scaledHeight, $radius), $scaledWidth, $scaledHeight);

            // 3. Trimmed to the thickened ink, with a little air around it.
            [$left, $top, $right, $bottom] = $this->inkBounds($bold, $scaledWidth, $scaledHeight);
            $left = max(0, $left - 2);
            $top = max(0, $top - 2);
            $right = min($scaledWidth - 1, $right + 2);
            $bottom = min($scaledHeight - 1, $bottom + 2);

            $outWidth = $right - $left + 1;
            $outHeight = $bottom - $top + 1;

            $target = imagecreatetruecolor($outWidth, $outHeight);
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));

            for ($y = $top; $y <= $bottom; $y++) {
                for ($x = $left; $x <= $right; $x++) {
                    $strongest = $bold[$y][$x];

                    if ($strongest <= 0) {
                        continue;
                    }

                    imagesetpixel(
                        $target,
                        $x - $left,
                        $y - $top,
                        imagecolorallocatealpha($target, $red, $green, $blue, 127 - $strongest),
                    );
                }
            }

            ob_start();
            imagepng($target, null, 9);
            $png = (string) ob_get_clean();

            imagedestroy($target);

            return $png === '' ? null : $png;
        } finally {
            imagedestroy($source);

            if ($scaled) {
                imagedestroy($scaled);
            }
        }
    }

    /**
     * Thickens like a round nib rather than a square one: a square growth
     * for part of the radius, then a diamond for the rest, which together
     * make an octagon, close enough to a circle that curves stay curves
     * instead of turning into steps.
     *
     * @param  array<int, array<int, int>>  $opacity
     * @return array<int, array<int, int>>
     */
    private function dilateRound(array $opacity, int $width, int $height, int $radius): array
    {
        if ($radius <= 0) {
            return $opacity;
        }

        $square = (int) round($radius * 0.6);
        $out = $square > 0 ? $this->dilate($opacity, $width, $height, $square) : $opacity;

        // The diamond: one step to the four neighbours, repeated.
        for ($step = 0; $step < $radius - $square; $step++) {
            $next = $out;
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    $value = $out[$y][$x];
                    if ($x > 0 && $out[$y][$x - 1] > $value) {
                        $value = $out[$y][$x - 1];
                    }
                    if ($x < $width - 1 && $out[$y][$x + 1] > $value) {
                        $value = $out[$y][$x + 1];
                    }
                    if ($y > 0 && $out[$y - 1][$x] > $value) {
                        $value = $out[$y - 1][$x];
                    }
                    if ($y < $height - 1 && $out[$y + 1][$x] > $value) {
                        $value = $out[$y + 1][$x];
                    }
                    $next[$y][$x] = $value;
                }
            }
            $out = $next;
        }

        return $out;
    }

    /**
     * A one-pixel softening of the edge (a 3 x 3 average), so the thickened
     * stroke has the smooth edge a pen leaves, not a hard stair-step.
     *
     * @param  array<int, array<int, int>>  $opacity
     * @return array<int, array<int, int>>
     */
    private function smooth(array $opacity, int $width, int $height): array
    {
        $rows = [];
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rows[$y][$x] = ($opacity[$y][max(0, $x - 1)] + $opacity[$y][$x] + $opacity[$y][min($width - 1, $x + 1)]) / 3;
            }
        }

        $out = [];
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $out[$y][$x] = (int) round(($rows[max(0, $y - 1)][$x] + $rows[$y][$x] + $rows[min($height - 1, $y + 1)][$x]) / 3);
            }
        }

        return $out;
    }

    /**
     * The box the signature itself occupies, leaving out stray specks.
     *
     * The ink is grouped into separate marks (pieces that touch). The big
     * ones are the signature; a small mark is kept only if it sits close to
     * them, like the dot of an i or a full stop, and dropped if it is out on
     * its own, like a speck from a photo or a stray tap on the pad. Worked on
     * a coarse grid (cells of a few pixels), so a large photo costs no more
     * than a small drawing.
     *
     * @param  array<int, array<int, int>>  $opacity
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function signatureBounds(array $opacity, int $width, int $height): array
    {
        $cell = max(1, (int) ceil(max($width, $height) / 400));
        $columns = (int) ceil($width / $cell);
        $rows = (int) ceil($height / $cell);

        $grid = [];
        for ($gy = 0; $gy < $rows; $gy++) {
            for ($gx = 0; $gx < $columns; $gx++) {
                $inked = false;
                for ($y = $gy * $cell, $yEnd = min($height, ($gy + 1) * $cell); $y < $yEnd && ! $inked; $y++) {
                    for ($x = $gx * $cell, $xEnd = min($width, ($gx + 1) * $cell); $x < $xEnd; $x++) {
                        if ($opacity[$y][$x] >= 32) {
                            $inked = true;
                            break;
                        }
                    }
                }
                $grid[$gy][$gx] = $inked;
            }
        }

        // The separate marks, each with its size and box (in grid cells).
        $marks = [];
        $seen = [];
        for ($gy = 0; $gy < $rows; $gy++) {
            for ($gx = 0; $gx < $columns; $gx++) {
                if (! $grid[$gy][$gx] || isset($seen[$gy][$gx])) {
                    continue;
                }

                $mark = ['size' => 0, 'left' => $gx, 'top' => $gy, 'right' => $gx, 'bottom' => $gy];
                $stack = [[$gx, $gy]];
                $seen[$gy][$gx] = true;

                while ($stack !== []) {
                    [$cx, $cy] = array_pop($stack);
                    $mark['size']++;
                    $mark['left'] = min($mark['left'], $cx);
                    $mark['right'] = max($mark['right'], $cx);
                    $mark['top'] = min($mark['top'], $cy);
                    $mark['bottom'] = max($mark['bottom'], $cy);

                    for ($dy = -1; $dy <= 1; $dy++) {
                        for ($dx = -1; $dx <= 1; $dx++) {
                            $nx = $cx + $dx;
                            $ny = $cy + $dy;
                            if ($nx >= 0 && $ny >= 0 && $nx < $columns && $ny < $rows && $grid[$ny][$nx] && ! isset($seen[$ny][$nx])) {
                                $seen[$ny][$nx] = true;
                                $stack[] = [$nx, $ny];
                            }
                        }
                    }
                }

                $marks[] = $mark;
            }
        }

        if ($marks === []) {
            return $this->inkBounds($opacity, $width, $height);
        }

        // The signature proper: the marks holding a fair share of the ink.
        $total = array_sum(array_column($marks, 'size'));
        $core = array_values(array_filter($marks, fn (array $mark) => $mark['size'] >= 0.03 * $total));
        $core = $core === [] ? $marks : $core;

        $box = [
            min(array_column($core, 'left')), min(array_column($core, 'top')),
            max(array_column($core, 'right')), max(array_column($core, 'bottom')),
        ];

        // Small marks near it belong to it: the dot of an i, a full stop,
        // small letters written beside it. Only one further away than the
        // signature is tall is a speck.
        $reach = max(4, $box[3] - $box[1] + 1);
        foreach ($marks as $mark) {
            if ($mark['right'] >= $box[0] - $reach && $mark['left'] <= $box[2] + $reach
                && $mark['bottom'] >= $box[1] - $reach && $mark['top'] <= $box[3] + $reach) {
                $box = [min($box[0], $mark['left']), min($box[1], $mark['top']), max($box[2], $mark['right']), max($box[3], $mark['bottom'])];
            }
        }

        return [
            $box[0] * $cell,
            $box[1] * $cell,
            min($width - 1, ($box[2] + 1) * $cell - 1),
            min($height - 1, ($box[3] + 1) * $cell - 1),
        ];
    }

    /**
     * The signature's typical stroke width, in pixels: for a pen line, the
     * inked area divided by half its outline (a line w wide and L long has
     * an area of w x L and an outline of about 2L).
     *
     * @param  array<int, array<int, int>>  $opacity
     */
    private function strokeWidth(array $opacity, int $width, int $height): float
    {
        $area = 0;
        $edge = 0;
        $inked = fn (int $x, int $y) => $x >= 0 && $y >= 0 && $x < $width && $y < $height && $opacity[$y][$x] >= 64;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (! $inked($x, $y)) {
                    continue;
                }

                $area++;

                if (! $inked($x - 1, $y) || ! $inked($x + 1, $y) || ! $inked($x, $y - 1) || ! $inked($x, $y + 1)) {
                    $edge++;
                }
            }
        }

        return $edge === 0 ? 0.0 : 2 * $area / $edge;
    }

    /**
     * How opaque each pixel is, 0 (nothing) to 127 (solid).
     *
     * GD alpha runs 0 (opaque) to 127 (transparent), the opposite way round
     * to everything else, so opacity is read as 127 minus it.
     *
     * @return array<int, array<int, int>>
     */
    private function opacityMap(\GdImage $source, int $width, int $height): array
    {
        $map = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $map[$y][$x] = 127 - ((imagecolorat($source, $x, $y) >> 24) & 0x7F);
            }
        }

        return $map;
    }

    /**
     * Each pixel takes the strongest opacity within $radius of it: a stroke
     * grows outwards on every side, so a thin pen line reads as a confident
     * one at the sizes a signature is printed.
     *
     * Rows then columns, which gives the same square neighbourhood as
     * checking every pixel around each one at a fraction of the work.
     *
     * @param  array<int, array<int, int>>  $opacity
     * @return array<int, array<int, int>>
     */
    private function dilate(array $opacity, int $width, int $height, int $radius): array
    {
        $rows = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $strongest = 0;

                for ($nx = max(0, $x - $radius), $end = min($width - 1, $x + $radius); $nx <= $end; $nx++) {
                    $strongest = max($strongest, $opacity[$y][$nx]);
                }

                $rows[$y][$x] = $strongest;
            }
        }

        $out = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $strongest = 0;

                for ($ny = max(0, $y - $radius), $end = min($height - 1, $y + $radius); $ny <= $end; $ny++) {
                    $strongest = max($strongest, $rows[$ny][$x]);
                }

                $out[$y][$x] = $strongest;
            }
        }

        return $out;
    }

    /**
     * The smallest box holding every visible pixel. The whole image when
     * nothing is visible, so an empty upload still renders as before.
     *
     * @param  array<int, array<int, int>>  $opacity
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function inkBounds(array $opacity, int $width, int $height): array
    {
        $left = $width;
        $top = $height;
        $right = -1;
        $bottom = -1;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($opacity[$y][$x] > 8) {
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                }
            }
        }

        return $right < 0 ? [0, 0, $width - 1, $height - 1] : [$left, $top, $right, $bottom];
    }

    /**
     * A #rrggbb colour as red, green and blue.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
