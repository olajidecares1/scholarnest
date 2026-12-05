<?php

namespace App\Support;

/**
 * A value for a CSV cell that a spreadsheet will show, never run.
 *
 * Excel, Google Sheets and LibreOffice treat a cell starting with =, +, -, @
 * (or a tab or carriage return before them) as a formula. A school name, a
 * pupil's name or a remark typed as "=HYPERLINK(...)" would otherwise run in
 * the spreadsheet of whoever opens the export ("CSV injection"). A leading
 * apostrophe makes it plain text, and is not shown.
 */
final class SpreadsheetCell
{
    public static function safe(mixed $value): string|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<int, string|int|float>
     */
    public static function row(array $row): array
    {
        return array_map(self::safe(...), $row);
    }
}
