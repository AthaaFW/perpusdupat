<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\ExcelReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnnualReportController extends Controller
{
    /**
     * Export the annual school report for one school year (Juli - Juni).
     */
    public function export(Request $request, ExcelReportService $excelService): BinaryFileResponse
    {
        Gate::authorize('export', Loan::class);

        $currentStartYear = now()->month >= 7 ? now()->year : now()->year - 1;

        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:'.$currentStartYear],
        ]);

        $startYear = (int) $validated['tahun'];
        $filePath = $excelService->generateAnnualReport($startYear);

        return response()
            ->download($filePath, 'laporan_tahunan_'.$startYear.'-'.($startYear + 1).'.xlsx')
            ->deleteFileAfterSend(true);
    }
}
