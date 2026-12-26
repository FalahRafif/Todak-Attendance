<?php

namespace App\Http\Controllers\Web\Hrd\Attendances;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Alamat lama menu Monitoring Absensi. Semuanya kini saringan pada Absensi Harian. */
class AttendanceFilterRedirectController extends Controller
{
    public function notCheckedIn(Request $request): RedirectResponse
    {
        return $this->toFilter($request, 'not_checked_in');
    }

    public function incomplete(Request $request): RedirectResponse
    {
        return $this->toFilter($request, 'incomplete');
    }

    public function late(Request $request): RedirectResponse
    {
        return $this->toFilter($request, 'late');
    }

    public function outsideRadius(Request $request): RedirectResponse
    {
        return $this->toFilter($request, 'outside_radius');
    }

    private function toFilter(Request $request, string $filter): RedirectResponse
    {
        return redirect()->route('hrd.attendances', [...$request->except('page'), 'filter' => $filter]);
    }
}
