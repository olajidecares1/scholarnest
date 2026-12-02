<?php

use App\Services\GoldSignature;
use Illuminate\Support\Facades\Storage;

/**
 * Signatures on a report card print big and bold: strokes thickened, the
 * blank border of the upload trimmed off so the ink fills its space, the
 * Principal's in gold and the Class Teacher's in dark red.
 */
function thinSignatureOnWideBorder(): string
{
    $image = imagecreatetruecolor(900, 360);
    imagesavealpha($image, true);
    imagealphablending($image, false);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    $ink = imagecolorallocatealpha($image, 20, 30, 120, 0);
    imageline($image, 300, 180, 600, 160, $ink);   // a 1px line, 300 x 20
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

test('the blank border is trimmed and the stroke thickened', function () {
    Storage::disk('local')->put('signatures/thin.png', thinSignatureOnWideBorder());

    $path = app(GoldSignature::class)->pathFor('signatures/thin.png');
    $image = imagecreatefromstring(Storage::disk('local')->get($path));

    // Trimmed: the 900 x 360 upload was a 300 x 20 line in a wide blank
    // border; what is left is the line, as wide as it is long and not much
    // taller than it is thick.
    expect(imagesx($image) / imagesy($image))->toBeGreaterThan(8);

    // Thickened: a 1px line is now about 5px tall at any point along it.
    $solidInColumn = collect(range(0, imagesy($image) - 1))
        ->filter(fn ($y) => ((imagecolorat($image, (int) (imagesx($image) / 2), $y) >> 24) & 0x7F) < 64)
        ->count();

    expect($solidInColumn)->toBeGreaterThanOrEqual(5);
});

test('the class teacher\'s signature is dark red, the principal\'s gold, whatever ink they signed in', function () {
    Storage::disk('local')->put('signatures/thin2.png', thinSignatureOnWideBorder());

    $ownInk = imagecreatefromstring(Storage::disk('local')->get(app(GoldSignature::class)->pathFor('signatures/thin2.png', ownInk: true)));
    $gold = imagecreatefromstring(Storage::disk('local')->get(app(GoldSignature::class)->pathFor('signatures/thin2.png')));

    $colourAtMiddle = function ($image) {
        foreach (range(0, imagesy($image) - 1) as $y) {
            $rgba = imagecolorat($image, (int) (imagesx($image) / 2), $y);
            if ((($rgba >> 24) & 0x7F) === 0) {
                return [($rgba >> 16) & 0xFF, ($rgba >> 8) & 0xFF, $rgba & 0xFF];
            }
        }
    };

    // Signed in dark blue: the teacher's comes out dark red, the principal's gold.
    expect($colourAtMiddle($ownInk))->toBe([0x8B, 0x00, 0x00])
        ->and($colourAtMiddle($gold))->toBe([0xC8, 0xA3, 0x4A]);
});

/**
 * The same signature drawn at $scale: 1 for a laptop, 3 for a phone, whose
 * signature pad saves three times the pixels with a line three times thicker.
 */
function signatureDrawnAt(int $scale): string
{
    $image = imagecreatetruecolor(500 * $scale, 200 * $scale);
    imagesavealpha($image, true);
    imagealphablending($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagesetthickness($image, 2 * $scale);
    $ink = imagecolorallocatealpha($image, 15, 20, 40, 0);
    // A loop, a stroke across and a tail: enough of a shape to measure.
    imagearc($image, 120 * $scale, 100 * $scale, 120 * $scale, 110 * $scale, 0, 360, $ink);
    imageline($image, 60 * $scale, 150 * $scale, 440 * $scale, 60 * $scale, $ink);
    imageline($image, 300 * $scale, 120 * $scale, 420 * $scale, 150 * $scale, $ink);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/** How many solid pixels the image has, per pixel of its height. */
function inkPerRow(GdImage $image): float
{
    $solid = 0;
    for ($y = 0; $y < imagesy($image); $y++) {
        for ($x = 0; $x < imagesx($image); $x++) {
            if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) < 64) {
                $solid++;
            }
        }
    }

    return $solid / imagesy($image);
}

test('a signature signed on a phone prints as big and bold as one signed on a laptop', function () {
    Storage::disk('local')->put('signatures/laptop.png', signatureDrawnAt(1));
    Storage::disk('local')->put('signatures/phone.png', signatureDrawnAt(3));

    $signatures = app(GoldSignature::class);
    // The Principal's (gold) from a laptop, the Class Teacher's (own ink) from a phone.
    $laptop = imagecreatefromstring(Storage::disk('local')->get($signatures->pathFor('signatures/laptop.png')));
    $phone = imagecreatefromstring(Storage::disk('local')->get($signatures->pathFor('signatures/phone.png', ownInk: true)));

    // The same size...
    expect(abs(imagesy($laptop) - imagesy($phone)))->toBeLessThanOrEqual(3)
        ->and(abs(imagesx($laptop) - imagesx($phone)))->toBeLessThanOrEqual(8);

    // ...and the same weight of line, within a tenth.
    $ratio = inkPerRow($phone) / inkPerRow($laptop);
    expect($ratio)->toBeGreaterThan(0.9)->toBeLessThan(1.1);
});

test('a fine-pen signature is thickened to the same weight as a thick-pen one', function () {
    $draw = function (int $thickness): string {
        $image = imagecreatetruecolor(600, 240);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagesetthickness($image, $thickness);
        $ink = imagecolorallocatealpha($image, 15, 20, 40, 0);
        imagearc($image, 150, 120, 150, 140, 0, 360, $ink);
        imageline($image, 70, 180, 530, 70, $ink);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    };
    Storage::disk('local')->put('signatures/fine.png', $draw(1));
    Storage::disk('local')->put('signatures/thick.png', $draw(4));

    $signatures = app(GoldSignature::class);
    $fine = imagecreatefromstring(Storage::disk('local')->get($signatures->pathFor('signatures/fine.png')));
    $thick = imagecreatefromstring(Storage::disk('local')->get($signatures->pathFor('signatures/thick.png')));

    $ratio = inkPerRow($fine) / inkPerRow($thick);
    expect($ratio)->toBeGreaterThan(0.8)->toBeLessThan(1.25);
});

test('stray specks far from a signature are left out, so it is not shrunk into a small blur', function () {
    $image = imagecreatetruecolor(1080, 450);
    imagesavealpha($image, true);
    imagealphablending($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagesetthickness($image, 7);
    $ink = imagecolorallocatealpha($image, 10, 20, 60, 0);
    // The signature: about 330 x 120 in the middle of a phone-sized pad.
    for ($t = 1; $t <= 300; $t++) {
        imageline($image, (int) (380 + ($t - 1) * 1.1), (int) (225 + sin(($t - 1) / 9) * 45), (int) (380 + $t * 1.1), (int) (225 + sin($t / 9) * 45), $ink);
    }
    // ...and specks in three corners, as a photo or a stray tap leaves.
    imagefilledellipse($image, 30, 25, 8, 8, $ink);
    imagefilledellipse($image, 1050, 30, 6, 6, $ink);
    imagefilledellipse($image, 40, 430, 5, 5, $ink);
    ob_start();
    imagepng($image);
    Storage::disk('local')->put('signatures/specks.png', (string) ob_get_clean());

    $out = imagecreatefromstring(Storage::disk('local')->get(app(GoldSignature::class)->pathFor('signatures/specks.png', ownInk: true)));

    // Shaped like the signature (wider than tall, about 330:100), not like
    // the whole pad (1080:450), and the corners are empty.
    expect(imagesx($out) / imagesy($out))->toBeGreaterThan(2.8)
        ->and(((imagecolorat($out, 1, 1) >> 24) & 0x7F))->toBe(127)
        ->and(((imagecolorat($out, imagesx($out) - 2, 1) >> 24) & 0x7F))->toBe(127);
});
