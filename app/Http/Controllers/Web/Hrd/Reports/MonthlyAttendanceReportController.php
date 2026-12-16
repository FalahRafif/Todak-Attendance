<?php

namespace App\Http\Controllers\Web\Hrd\Reports;

use App\Http\Controllers\Controller;
use App\Services\Hrd\HrdService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonthlyAttendanceReportController extends Controller
{
    public function index(Request $request, HrdService $hrdService): View
    {
        return view('pages.hrd.reports.monthly', $hrdService->monthlyReportData($request));
    }

    public function generate(Request $request, HrdService $hrdService): RedirectResponse
    {
        $months = $hrdService->generateMonthlyReportRange(DateRange::fromRequest($request, DateRange::MONTH)->limitedToOneYear());

        return back()->with('success', $months > 0 ? "Rekap {$months} bulan berhasil dihitung ulang." : 'Tidak ada bulan yang bisa dihitung; rentang dimulai setelah hari ini.');
    }
}
