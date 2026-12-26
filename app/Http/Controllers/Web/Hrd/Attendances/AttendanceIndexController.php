<?php

namespace App\Http\Controllers\Web\Hrd\Attendances;

use App\Http\Controllers\Controller;
use App\Services\Hrd\AttendanceRosterService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceIndexController extends Controller
{
    public function __invoke(Request $request, AttendanceRosterService $roster): View
    {
        return view('pages.hrd.attendances.roster', $roster->pageData($request, 'Absensi Harian'));
    }
}
