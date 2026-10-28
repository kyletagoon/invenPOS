<?php

namespace App\Http\Controllers;

use App\Services\DailySheetExport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailySheetController extends Controller
{
    public function __construct(private DailySheetExport $exporter)
    {
    }

    public function download(Request $request): StreamedResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $from = Carbon::parse($request->query('from', now()->subDays(6)->toDateString()))->startOfDay();
        $to = Carbon::parse($request->query('to', now()->toDateString()))->startOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        // Safety limit: at most 31 tabs per file
        if ($from->diffInDays($to) > 30) {
            $from = $to->copy()->subDays(30);
        }

        $spreadsheet = $this->exporter->build($from, $to);
        $filename = 'daily-sheet_' . $from->toDateString() . '_to_' . $to->toDateString() . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}