<?php

namespace App\Support;

use Carbon\Carbon;

/** Readable download names, e.g. "Sales Export - Nov 01 to Nov 03, 2026.csv". */
class ReportFileName
{
    public static function make(string $title, Carbon $from, Carbon $to, string $ext): string
    {
        if ($from->isSameDay($to)) {
            $range = $from->format('M d, Y');
        } elseif ($from->year === $to->year) {
            $range = $from->format('M d') . ' to ' . $to->format('M d, Y');
        } else {
            $range = $from->format('M d, Y') . ' to ' . $to->format('M d, Y');
        }

        return "{$title} - {$range}.{$ext}";
    }
}
