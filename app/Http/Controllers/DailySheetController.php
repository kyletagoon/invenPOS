<?php

namespace App\Http\Controllers;

use App\Services\DailySheetExport;
use App\Support\ReportFileName;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailySheetController extends Controller
{
    public function __construct(private DailySheetExport $exporter) {}

    public function download(Request $request): StreamedResponse
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'counted' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        [$period, $from, $to] = ReportPeriod::resolve($request, '7_days');

        $counted = $request->filled('counted') ? (float) $request->query('counted') : null;

        // THIS PASSES THE PERIOD
        $spreadsheet = $this->exporter->build($from, $to, $counted, $period);
        $filename = ReportFileName::make('Report', $from, $to, 'xlsx');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
