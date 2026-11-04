<?php

namespace App\Exports;

use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One way to export the sales report (CSV, Excel, PDF...).
 * To add a new format: write a new class that implements this, then list it in DomainServiceProvider.
 */
interface ReportExporter
{
    /** The word used in the link, for example "csv". */
    public function format(): string;

    public function export(Carbon $from, Carbon $to): StreamedResponse;
}
