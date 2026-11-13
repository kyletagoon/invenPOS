<?php

namespace App\Exports;

use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface ReportExporter
{
    /** The word used in the link, for example "csv". */
    public function format(): string;

    // ADDED $period PARAMETER HERE
    public function export(Carbon $from, Carbon $to, string $period = 'custom'): StreamedResponse;
}