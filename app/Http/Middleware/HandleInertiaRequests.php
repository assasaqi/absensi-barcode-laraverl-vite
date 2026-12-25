<?php

namespace App\Http\Middleware;

use App\Models\AcademicYear;
use App\Models\SchoolSetting;
use App\Support\AppRelease;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $setting = SchoolSetting::currentOrNull();
        $activeYear = AcademicYear::current();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'role' => $user->role,
                    'teacherId' => $user->teacher_id ? (int) $user->teacher_id : null,
                    'isActive' => (bool) $user->is_active,
                    'homeroomClassIds' => $user->activeHomeroomClassIds(),
                    'isWakaKurikulum' => $user->isWakaKurikulum(),
                ] : null,
            ],
            'schoolSetting' => $setting ? [
                'id' => $setting->id,
                'name' => $setting->name,
                'npsn' => $setting->npsn,
                'address' => $setting->address,
                'logoUrl' => $setting->logo_path
                    ? route('school.logo', ['v' => $setting->updated_at?->timestamp ?? 1])
                    : null,
                'principalName' => $setting->principal_name,
                'principalNip' => $setting->principal_nip,
                'timezone' => $setting->timezone,
                'operationalDays' => array_map('intval', $setting->operational_days ?? [1, 2, 3, 4, 5]),
                'scanCooldownMinutes' => (int) $setting->scan_cooldown_minutes,
                'piketLocationEnabled' => (bool) ($setting->piket_location_enabled ?? false),
                'locationConfigured' => $setting->hasConfiguredLocation(),
                'locationLatitude' => $user?->role === 'admin' && $setting->location_latitude !== null
                    ? (float) $setting->location_latitude
                    : null,
                'locationLongitude' => $user?->role === 'admin' && $setting->location_longitude !== null
                    ? (float) $setting->location_longitude
                    : null,
                'locationRadiusMeters' => (int) ($setting->location_radius_meters ?: 100),
                'recaptchaEnabled' => $setting->isRecaptchaActive(),
                'recaptchaSiteKey' => $setting->isRecaptchaActive() ? (string) $setting->recaptcha_site_key : null,
            ] : null,
            'activeAcademicYear' => $activeYear ? [
                'id' => $activeYear->id,
                'name' => $activeYear->name,
                'semester' => $activeYear->semester,
                'startDate' => $activeYear->start_date?->format('Y-m-d'),
                'endDate' => $activeYear->end_date?->format('Y-m-d'),
                'isActive' => (bool) $activeYear->is_active,
            ] : null,
            'appRelease' => AppRelease::payload($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
        ];
    }
}
