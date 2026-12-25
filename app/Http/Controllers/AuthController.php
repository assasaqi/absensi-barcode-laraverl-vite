<?php

namespace App\Http\Controllers;

use App\Models\SchoolSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AuthController extends Controller
{
    public static function homePathForRole(string $role): string
    {
        return match ($role) {
            'guru' => '/guru',
            'kepala_madrasah' => '/reports/daily',
            default => '/dashboard',
        };
    }

    public function showLogin(Request $request): InertiaResponse|RedirectResponse
    {
        if ($user = $request->user()) {
            if (! $user->is_active) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return Inertia::render('LoginPage');
            }

            return redirect()->to(self::homePathForRole($user->role));
        }

        return Inertia::render('LoginPage');
    }

    public function login(Request $request): RedirectResponse
    {
        $setting = SchoolSetting::currentOrNull();
        $recaptchaActive = (bool) $setting?->isRecaptchaActive();

        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
            'recaptcha_token' => $recaptchaActive ? ['required', 'string'] : ['nullable', 'string'],
        ], [
            'username.required' => 'Nama pengguna wajib diisi.',
            'username.max' => 'Nama pengguna maksimal 150 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'recaptcha_token.required' => 'Silakan centang verifikasi Google reCAPTCHA terlebih dahulu.',
        ]);

        if ($recaptchaActive && $setting) {
            try {
                $verifyResponse = Http::asForm()
                    ->timeout(5)
                    ->post('https://www.google.com/recaptcha/api/siteverify', [
                        'secret' => (string) $setting->recaptcha_secret_key,
                        'response' => (string) $credentials['recaptcha_token'],
                        'remoteip' => $request->ip(),
                    ]);

                $verified = $verifyResponse->ok() && (bool) ($verifyResponse->json('success') ?? false);
            } catch (\Throwable) {
                $verified = false;
            }

            if (! $verified) {
                return back()->withErrors([
                    'recaptcha_token' => 'Verifikasi Google reCAPTCHA gagal atau kedaluwarsa. Silakan centang ulang.',
                ])->onlyInput('username');
            }
        }

        $username = trim($credentials['username']);

        /** @var User|null $user */
        $user = User::query()->where('username', $username)->first();

        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->password)) {
            return back()->withErrors([
                'username' => 'Nama pengguna atau kata sandi salah, atau akun sedang nonaktif.',
            ])->onlyInput('username');
        }

        Auth::login($user, remember: false);
        $request->session()->regenerate();

        $target = self::homePathForRole($user->role);

        return redirect()->intended($target);
    }

    public function logout(Request $request): RedirectResponse|HttpResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->header('Clear-Site-Data', '"cache", "storage"');
    }

    public function verifyKioskExit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'credential' => ['required', 'string', 'max:100'],
        ]);

        /** @var User|null $user */
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            return response()->json(['ok' => false, 'message' => 'Sesi tidak ditemukan atau akun nonaktif.'], 401);
        }

        $input = trim($validated['credential']);
        $matchesPin = $user->kiosk_pin_hash && Hash::check($input, $user->kiosk_pin_hash);
        $matchesPassword = Hash::check($input, $user->password);

        if (! $matchesPin && ! $matchesPassword) {
            return response()->json([
                'ok' => false,
                'message' => 'PIN pemindai atau kata sandi akun tidak sesuai.',
            ], 422);
        }

        return response()->json(['ok' => true]);
    }
}
