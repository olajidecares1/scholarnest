<?php

namespace App\Support;

use ZipArchive;

/**
 * Reads one file out of an uploaded .docx or .xlsx (both are zip files)
 * without trusting how big it says it will be once unpacked.
 *
 * A "zip bomb" is a small upload that unpacks to gigabytes: a 2 MB .docx can
 * hold a document.xml of several gigabytes of repeated text. Read whole, it
 * exhausts the server's memory and takes the page (or the queue worker) down.
 * The unpacked size is checked first; anything bigger than a real school
 * document ever is, is treated as missing.
 */
final class SafeZip
{
    /** Far beyond any real question paper or class list. */
    public const MAX_ENTRY_BYTES = 64 * 1024 * 1024;

    public static function read(ZipArchive $zip, string $name, int $maxBytes = self::MAX_ENTRY_BYTES): string|false
    {
        $stat = $zip->statName($name);

        if ($stat === false || ! isset($stat['size']) || $stat['size'] > $maxBytes) {
            return false;
        }

        $stream = $zip->getStream($name);

        if ($stream === false) {
            return false;
        }

        // The size in the zip's own index can lie, so the reading stops at
        // the limit whatever the index said.
        $contents = stream_get_contents($stream, $maxBytes + 1);
        fclose($stream);

        return $contents === false || strlen($contents) > $maxBytes ? false : $contents;
    }
}
