<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Branding;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Halaman depan promosi. Hanya merek Toktok yang punya halaman ini; merek lain tetap langsung ke login.
 */
class LandingController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        return Branding::key() === 'toktok' ? view('pages.landing.index') : redirect()->route('login');
    }
}
