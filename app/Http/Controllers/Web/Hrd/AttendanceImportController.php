<?php

namespace App\Http\Controllers\Web\Hrd;

use App\Http\Controllers\Controller;
use App\Models\AttendanceImport;
use App\Services\ActivityLogService;
use App\Services\Hrd\FingerprintImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Impor absensi dari ekspor dashboard mesin fingerprint (CSV). Uji coba (dry run) membaca dan memeriksa berkas
 * tanpa menyimpan apa pun.
 */
class AttendanceImportController extends Controller
{
    public function index(): View
    {
        return view('pages.hrd.attendance-imports.index', [
            'title' => 'Impor Absensi Fingerprint',
            'imports' => AttendanceImport::query()->with('importer')->where('delete_status', false)->latest('imported_at')->paginate(10),
            'result' => session('import_result'),
        ]);
    }

    public function store(Request $request, FingerprintImportService $service): RedirectResponse
    {
        $payload = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'dry_run' => ['nullable', 'boolean'],
        ]);
        $file = $request->file('file');
        $dryRun = (bool) ($payload['dry_run'] ?? false);

        try {
            $summary = $service->import($file->getRealPath(), $file->getClientOriginalName(), $dryRun);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['file' => $exception->getMessage()]);
        }

        if (! $dryRun) {
            app(ActivityLogService::class)->log('attendance_import', 'create', 'HRD impor absensi fingerprint', null, [
                'file_name' => $summary['file_name'], 'created' => $summary['created'], 'updated' => $summary['updated'], 'skipped' => $summary['skipped'], 'rejected' => $summary['rejected'],
            ]);
        }

        return redirect()->route('hrd.attendance-imports')
            ->with('import_result', $summary)
            ->with('success', $dryRun ? 'Uji coba selesai; tidak ada data yang disimpan.' : 'Impor selesai.')
            ->withFragment('hasil-impor');
    }
}
