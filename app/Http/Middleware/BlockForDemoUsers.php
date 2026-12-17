<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak fitur yang mengubah data bersama atau hasil penilaian bila dipakai akun demo (users.is_demo).
 * Akun biasa tidak terpengaruh.
 */
class BlockForDemoUsers
{
    public const MESSAGE = 'Fitur ini dinonaktifkan pada akun demo.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isDemo()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        if ($request->isMethodSafe()) {
            return redirect()->route('hrd.dashboard')->with('error', self::MESSAGE);
        }

        return redirect()->back()->with('error', self::MESSAGE);
    }
}
