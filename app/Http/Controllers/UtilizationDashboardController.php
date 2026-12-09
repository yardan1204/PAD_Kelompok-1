<?php

namespace App\Http\Controllers;

use App\Http\Requests\UtilizationDashboardRequest;
use App\Services\UtilizationDashboardService;
use App\Services\UtilizationExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller untuk menyajikan Live Utilization Dashboard ruangan kampus.
 * Menyediakan data komputasi utilisasi, perbandingan jadwal vs realisasi,
 * dan deteksi ghost booking baik dalam format View Blade maupun JSON.
 */
class UtilizationDashboardController extends Controller
{
    public function __construct(
        private readonly UtilizationDashboardService $dashboard
    ) {
    }

    /**
     * Live dashboard utilisasi (default: minggu berjalan).
     * Tambahkan header Accept: application/json untuk mendapat data JSON.
     */
    public function index(UtilizationDashboardRequest $request): View|JsonResponse
    {
        $data = $this->dashboard->build($request->period());

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return view('dashboard.utilization', $data);
    }

    /**
     * Unduh Laporan Utilisasi sebagai XLSX (Rekap, sheet per ruang, Keterangan) untuk periode yang sama
     * dengan halaman (?start=&end=, validasi UtilizationDashboardRequest). Angka dihitung Strategy yang sama.
     */
    public function export(UtilizationDashboardRequest $request, UtilizationExportService $export): StreamedResponse
    {
        $period = $request->period();
        $spreadsheet = $export->workbook($period, $request->user());

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $export->filename($period), ['Content-Type' => UtilizationExportService::CONTENT_TYPE]);
    }
}
