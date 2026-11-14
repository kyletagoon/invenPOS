<?php

namespace App\Support;

/** Preserve numeric values while preventing spreadsheet execution of user text. */
class CsvCell
{
    public static function literal(mixed $value): mixed
    {
        if (is_string($value) && ! is_numeric($value)
            && preg_match('/^[\s\x{FEFF}]*[=+\-@]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
