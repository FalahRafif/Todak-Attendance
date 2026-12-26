<?php

namespace App\Http\Controllers\Web\Hrd\Saw;

use App\Http\Controllers\Controller;
use App\Models\SawResult;
use App\Models\SawRun;
use App\Services\Hrd\SawService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SawRankingController extends Controller
{
    public function index(Request $request): View
    {
        [$type, $year, $month] = $this->period($request);
        $run = SawRun::query()->where('period_type', $type)->where('year', $year)->where('month', $month)->first();
        $items = $run === null ? null : SawResult::query()->where('run_id', $run->id)->with(['employee.department', 'employee.position'])->orderBy('rank_no')->orderBy('employee_id')->paginate(50)->withQueryString();

        return view('pages.hrd.saw.ranking', ['title' => 'Peringkat Kedisiplinan Karyawan (SAW)', 'type' => $type, 'year' => $year, 'month' => $month, 'run' => $run, 'items' => $items]);
    }

    public function generate(Request $request, SawService $sawService): RedirectResponse
    {
        $payload = $request->validate(['type' => ['required', 'in:monthly,semester,annual'], 'year' => ['required', 'integer', 'min:2000', 'max:'.now()->year], 'month' => ['required', 'integer', 'between:1,12']]);
        $type = $payload['type'];
        $year = (int) $payload['year'];
        $month = $type === SawRun::PERIOD_SEMESTER ? self::semesterEndMonth((int) $payload['month']) : (int) $payload['month'];
        $firstMonth = $type === SawRun::PERIOD_SEMESTER ? $month - 5 : $month;

        if (Carbon::create($year, $firstMonth, 1)->startOfDay()->gt(now())) {
            return back()->withInput()->withErrors(['month' => 'Periode tidak boleh di masa depan.']);
        }

        $run = match ($type) {
            SawRun::PERIOD_ANNUAL => $sawService->generateAnnual($year, $month),
            SawRun::PERIOD_SEMESTER => $sawService->generateSemester($year, $month === 12 ? 2 : 1),
            default => $sawService->generateMonthly($year, $month),
        };
        $payload['month'] = $month;

        return redirect()->route('hrd.saw.ranking', ['type' => $payload['type'], 'year' => $payload['year'], 'month' => $payload['month']])
            ->with('success', 'Penilaian SAW berhasil dihitung untuk '.$run->total_employees.' karyawan.');
    }

    public function export(Request $request, SawService $sawService): StreamedResponse|RedirectResponse
    {
        [$type, $year, $month] = $this->period($request);
        $run = SawRun::query()->where('period_type', $type)->where('year', $year)->where('month', $month)->first();
        if ($run === null) {
            return redirect()->route('hrd.saw.ranking', ['type' => $type, 'year' => $year, 'month' => $month])->withErrors(['month' => 'Periode ini belum dihitung. Klik Hitung dahulu.']);
        }

        $headers = $sawService->exportHeaders($run);
        $rows = $sawService->exportRows($run);

        return Response::streamDownload(function () use ($headers, $rows): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        }, sprintf('saw-%s-%d-%02d.csv', $type, $year, $month), ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: string, 1: int, 2: int}
     */
    private function period(Request $request): array
    {
        $default = now()->subMonthNoOverflow();
        $type = in_array($request->input('type'), [SawRun::PERIOD_ANNUAL, SawRun::PERIOD_SEMESTER], true) ? (string) $request->input('type') : SawRun::PERIOD_MONTHLY;
        $month = min(12, max(1, (int) $request->input('month', $default->month)));

        return [$type, (int) $request->input('year', $default->year), $type === SawRun::PERIOD_SEMESTER ? self::semesterEndMonth($month) : $month];
    }

    /**
     * Semester disimpan dengan bulan akhirnya: bulan 1-6 menjadi 6 (semester 1), bulan 7-12 menjadi 12 (semester 2).
     */
    private static function semesterEndMonth(int $month): int
    {
        return $month <= 6 ? 6 : 12;
    }
}
