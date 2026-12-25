<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AppRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    public function release(Request $request): JsonResponse
    {
        return response()
            ->json(AppRelease::payload($request))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function acknowledgeRelease(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json(['message' => 'Tidak terautentikasi.'], 401);
        }

        $validated = $request->validate([
            'version' => ['required', 'string', 'max:32', 'regex:/^[0-9A-Za-z._-]+$/'],
        ]);

        $cookie = AppRelease::recordAcknowledgment($user, $request, (string) $validated['version']);

        return response()
            ->json(AppRelease::payload($request))
            ->withCookie($cookie)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            if (! $user->is_active) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return redirect('/login');
            }

            return redirect()->to(AuthController::homePathForRole($user->role));
        }

        return redirect('/login');
    }
}
