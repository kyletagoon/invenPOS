<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\DailySheetExport;
use App\Services\DailyStockCounts;
use App\Support\ReportFileName;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailySheetController extends Controller
{
    public function __construct(private DailySheetExport $exporter) {}

    public function download(Request $request, DailyStockCounts $stockCounts): StreamedResponse
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'skip_cash' => ['sometimes', 'boolean'],
            'counted' => [$request->isMethod('post') && ! $request->boolean('skip_cash') ? 'required' : 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'revision' => ['sometimes', 'integer', 'min:0'],
            'correction_reason' => ['nullable', 'string', 'max:255'],
            'actual_stock' => ['array'],
            'actual_stock.*' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ]);

        [$period, $from, $to] = ReportPeriod::resolve($request, '7_days');

        $counted = ! $request->boolean('skip_cash') && $request->filled('counted') ? (float) $request->input('counted') : null;
        $actualStock = null;
        if ($request->isMethod('post') && ! ReportPeriod::summarized($period)) {
            $counts = $request->input('actual_stock', []);
            $productIds = Product::pluck('id')->all();
            if (array_diff($productIds, array_keys($counts)) || array_diff(array_keys($counts), $productIds)) {
                throw ValidationException::withMessages(['actual_stock' => 'Enter an actual stock count for every current product.']);
            }
            $actualStock = array_map('intval', $counts);
        }

        if ($actualStock !== null && $request->boolean('skip_cash')) {
            $savedCash = $stockCounts->record($to)?->counted_cash;
            $counted = $savedCash === null ? null : (float) $savedCash;
        }
        $skipCash = $request->boolean('skip_cash');
        $exportStock = $actualStock;
        if ($request->isMethod('get') && $skipCash) {
            $exportStock = [];
        } elseif ($request->isMethod('get') && ! ReportPeriod::summarized($period)) {
            $saved = $stockCounts->record($to);
            if ($saved) {
                $skipCash = $skipCash || $saved->counted_cash === null;
                $exportStock = json_decode($saved->quantities, true, flags: JSON_THROW_ON_ERROR);
                $counted = $saved->counted_cash === null ? $counted : (float) $saved->counted_cash;
            }
        }

        $spreadsheet = $this->exporter->build($from, $to, $counted, $period, $exportStock, $skipCash);
        if ($actualStock !== null) {
            $stockCounts->save($to, $actualStock, $counted, $request->integer('revision'),
                $request->input('correction_reason'), $request->user());
        }
        $filename = ReportFileName::make('Report', $from, $to, 'xlsx');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
