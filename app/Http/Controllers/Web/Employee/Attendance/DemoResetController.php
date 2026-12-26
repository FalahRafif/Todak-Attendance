<?php

namespace App\Http\Controllers\Web\Employee\Attendance;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Demo\DemoDataService;
use Illuminate\Http\RedirectResponse;

/**
 * Akun demo dapat menghapus absensi hari ini miliknya sendiri supaya bisa mencoba absen lagi.
 */
class DemoResetController extends Controller
{
    public function __invoke(DemoDataService $demo): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isDemo(), 403);

        $employee = $user->employee;
        abort_if($employee === null, 403);

        $deleted = $demo->resetToday($employee);

        return redirect()->route('employee.attendance')->with(
            'success',
            $deleted > 0 ? 'Absensi hari ini direset. Anda bisa mencoba absen lagi.' : 'Belum ada absensi hari ini yang perlu direset.',
        );
    }
}
