<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private AuthService $authService)
    {
    }

    /** Batas percobaan masuk yang gagal per email dan alamat IP, dalam satu jendela waktu. */
    private const MAX_FAILED_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function login(LoginRequest $request): RedirectResponse
    {
        $throttleKey = Str::lower($request->email()).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILED_ATTEMPTS)) {
            return back()
                ->withErrors(['email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam '.RateLimiter::availableIn($throttleKey).' detik.'])
                ->withInput($request->only('email'));
        }

        if ($this->authService->attempt($request->email(), $request->password(), $request->remember())) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            $user = $request->user()?->loadMissing('role');

            if (!$user instanceof User || !$this->authService->isInternalUser($user)) {
                $this->authService->clearInternalSession($request);
                $this->authService->logout();

                return back()
                    ->withErrors(['email' => 'Akun ini belum memiliki akses ke panel internal.'])
                    ->withInput($request->only('email'));
            }

            $this->authService->syncInternalSession($request, $user);
            $dashboardRoute = $this->authService->resolveDashboardRoute($user) ?? 'admin.dashboard';

            return redirect()->route($dashboardRoute);
        }

        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        return back()
            ->withErrors(['email' => 'Email atau password salah.'])
            ->withInput($request->only('email'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->authService->clearInternalSession($request);
        $this->authService->logout();

        return redirect()->route('login');
    }
}
