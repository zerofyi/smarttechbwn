<?php

namespace App\Http\Controllers;

use App\Services\CaReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * CA Reports — distributor / store panel only.
 *
 * Every route lives under the distributor group (auth + verified +
 * distributor middleware, prefix distributor). All data is scoped to
 * distributor_id = Auth::id(); another distributor's invoices, purchases
 * and online orders are never queried, so they can never leak.
 *
 * No database writes happen here. PDFs use barryvdh/laravel-dompdf
 * (already installed); CSVs are hand-rolled fputcsv in CaReportService
 * (same pattern as LoanController::export). No new packages.
 */
class CaReportController extends Controller
{
    public function __construct(protected CaReportService $reports) {}

    protected function period(Request $request): array
    {
        return $this->reports->resolvePeriod($request->query());
    }

    protected function periodQuery(array $period): array
    {
        return $period['input'];
    }

    /** Hub: period picker + Business Overview + links to R1–R7. */
    public function index(Request $request)
    {
        $period = $this->period($request);
        $distributorId = (int) Auth::id();
        $pack = $this->reports->pack($distributorId, $period['from'], $period['to']);

        return view('distributor.ca-reports.index', [
            'period' => $period,
            'periodQuery' => $this->periodQuery($period),
            'shop' => $pack['shop'],
            'overview' => $pack['overview'],
            'sales' => $pack['sales'],
            'purchases' => $pack['purchases'],
            'online' => $pack['online'],
            'warnings' => $pack['warnings'],
            'reports' => CaReportService::REPORTS,
        ]);
    }

    /** One report on screen (R1–R7). */
    public function show(Request $request, string $report)
    {
        if (! array_key_exists($report, CaReportService::REPORTS)) {
            abort(404);
        }

        $period = $this->period($request);
        $distributorId = (int) Auth::id();
        $data = $this->reports->reportData($report, $distributorId, $period['from'], $period['to']);
        $warnings = $this->reports->warnings(
            $distributorId,
            $report === 'sales' ? $data : $this->reports->salesRegister($distributorId, $period['from'], $period['to']),
            $report === 'purchases' ? $data : $this->reports->purchaseRegister($distributorId, $period['from'], $period['to']),
            $report === 'online' ? $data : $this->reports->onlineAddendum($distributorId, $period['from'], $period['to']),
        );

        return view('distributor.ca-reports.report', [
            'report' => $report,
            'title' => CaReportService::REPORTS[$report],
            'period' => $period,
            'periodQuery' => $this->periodQuery($period),
            'shop' => $this->reports->shopFor($distributorId),
            'data' => $data,
            'warnings' => $warnings,
            'reports' => CaReportService::REPORTS,
        ]);
    }

    /** One report as PDF (DomPDF). */
    public function pdf(Request $request, string $report)
    {
        if (! array_key_exists($report, CaReportService::REPORTS)) {
            abort(404);
        }

        $period = $this->period($request);
        $distributorId = (int) Auth::id();
        $data = $this->reports->reportData($report, $distributorId, $period['from'], $period['to']);

        $pdf = Pdf::loadView('distributor.ca-reports.pdf', [
            'report' => $report,
            'title' => CaReportService::REPORTS[$report],
            'period' => $period,
            'shop' => $this->reports->shopFor($distributorId),
            'data' => $data,
            'warnings' => $this->reports->warnings($distributorId,
                $this->reports->salesRegister($distributorId, $period['from'], $period['to']),
                $this->reports->purchaseRegister($distributorId, $period['from'], $period['to']),
                $this->reports->onlineAddendum($distributorId, $period['from'], $period['to'])),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('ca-report-'.$report.'-'.$period['from']->format('Y-m-d').'-to-'.$period['to']->format('Y-m-d').'.pdf');
    }

    /** One report as CSV (hand-rolled fputcsv, no new package). */
    public function csv(Request $request, string $report)
    {
        if (! array_key_exists($report, CaReportService::REPORTS)) {
            abort(404);
        }

        $period = $this->period($request);
        $distributorId = (int) Auth::id();
        $data = $this->reports->reportData($report, $distributorId, $period['from'], $period['to']);
        $csv = $this->reports->reportCsv($report, $data, $period, $this->reports->shopFor($distributorId));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ca-report-'.$report.'-'.$period['from']->format('Y-m-d').'-to-'.$period['to']->format('Y-m-d').'.csv"',
        ]);
    }

    /** Combined CA Pack PDF: cover + R1–R7 in order. */
    public function packPdf(Request $request)
    {
        $period = $this->period($request);
        $distributorId = (int) Auth::id();
        $pack = $this->reports->pack($distributorId, $period['from'], $period['to']);

        $pdf = Pdf::loadView('distributor.ca-reports.pack', [
            'period' => $period,
            'shop' => $pack['shop'],
            'pack' => $pack,
            'reports' => CaReportService::REPORTS,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('ca-pack-'.$period['from']->format('Y-m-d').'-to-'.$period['to']->format('Y-m-d').'.pdf');
    }
}
