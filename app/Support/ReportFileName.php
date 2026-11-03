<?php

namespace App\Support;

use Carbon\Carbon;

class ReportFileName
{
    /** "Style Scout PH - Daily Sales Report - Nov 01 to 03, 2026.xlsx" */
    public static function make(string $title, Carbon $from, Carbon $to, string $extension): string
    {
        $shop = (string) config('store.name', 'Style Scout PH');

        if ($from->isSameDay($to)) {
            $range = $from->format('M d, Y');
        } elseif ($from->year === $to->year && $from->month === $to->month) {
            $range = $from->format('M d') . ' to ' . $to->format('d, Y');
        } elseif ($from->year === $to->year) {
            $range = $from->format('M d') . ' to ' . $to->format('M d, Y');
        } else {
            $range = $from->format('M d, Y') . ' to ' . $to->format('M d, Y');
        }

        $name = $shop . ' - ' . $title . ' - ' . $range;

        // Remove characters Windows does not allow in file names
        $name = trim(preg_replace('/[\\\\\/:*?"<>|]+/', '', $name));

        return $name . '.' . ltrim($extension, '.');
    }
}