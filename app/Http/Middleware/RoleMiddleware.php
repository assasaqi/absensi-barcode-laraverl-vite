<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            if ($user) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Tidak terautentikasi atau akun nonaktif.'], 401);
            }

            return redirect()->route('login')->withErrors([
                'username' => 'Akun Anda sedang nonaktif. Hubungi Super Admin.',
            ]);
        }

        if ($roles !== []) {
            $allowed = false;

            foreach ($roles as $role) {
                if ($role === 'waka_kurikulum') {
                    if ($user->isWakaKurikulum()) {
                        $allowed = true;
                        break;
                    }

                    continue;
                }

                if ($user->role === $role) {
                    $allowed = true;
                    break;
                }
            }

            if (! $allowed) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Akses ditolak untuk peran Anda.'], 403);
                }

                abort(403, 'Akses ditolak untuk peran Anda.');
            }
        }

        return $next($request);
    }
}
