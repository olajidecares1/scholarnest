<?php

use App\Support\SafeZip;

/**
 * A .docx or .xlsx is a zip file, and a small zip can unpack to gigabytes.
 */
test('a file inside an upload is read normally', function () {
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('word/document.xml', '<w:document>Question 1</w:document>');
    $zip->close();

    $zip->open($path);
    expect(SafeZip::read($zip, 'word/document.xml'))->toBe('<w:document>Question 1</w:document>')
        ->and(SafeZip::read($zip, 'word/missing.xml'))->toBeFalse();
    $zip->close();
    unlink($path);
});

test('a file that unpacks to more than the limit is refused, not read into memory', function () {
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('word/document.xml', str_repeat('A', 2 * 1024 * 1024));
    $zip->close();

    // 2 MB of one letter packs into a few kilobytes: the shape of a zip bomb.
    expect(filesize($path))->toBeLessThan(50 * 1024);

    $zip->open($path);
    expect(SafeZip::read($zip, 'word/document.xml', 1024 * 1024))->toBeFalse()
        ->and(strlen((string) SafeZip::read($zip, 'word/document.xml')))->toBe(2 * 1024 * 1024);
    $zip->close();
    unlink($path);
});
