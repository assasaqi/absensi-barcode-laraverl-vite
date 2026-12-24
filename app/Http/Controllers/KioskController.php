<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceScanService;
use App\Support\AttendanceSerializer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KioskController extends Controller
{
    public function index(Request $request): Response
    {
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();

        $teachers = Teacher::query()
            ->select(['id', 'name', 'position', 'is_active'])
            ->orderBy('name')
            ->get();
        $classes = SchoolClass::query()
            ->select(['id', 'academic_year_id', 'name', 'level', 'homeroom_teacher_id'])
            ->orderBy('name')
            ->get();
        $students = Student::query()
            ->select(['id', 'name', 'gender', 'class_id', 'is_active'])
            ->orderBy('name')
            ->get();
        $attendances = $this->getTodayAttendances($today, $request->user());

        return Inertia::render('KioskPage', [
            'today' => $today,
            // Never expose qrToken or personal contact numbers to Kiosk UI
            'teachers' => $teachers->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false, includeContact: false))->values(),
            'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
            'students' => $students->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: false, includeContact: false))->values(),
            'todayAttendances' => $attendances,
        ]);
    }

    public function scan(Request $request, AttendanceScanService $scanService): JsonResponse
    {
        $validated = $request->validate([
            'qr_token' => ['required', 'string', 'max:128'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $locationError = SchoolSetting::current()->verifyActorLocation(
            $request->user(),
            $validated['latitude'] ?? null,
            $validated['longitude'] ?? null,
        );

        if ($locationError !== null) {
            return response()->json([
                'httpStatus' => 422,
                'code' => $locationError['code'],
                'tone' => 'err',
                'headline' => match ($locationError['code']) {
                    'LOCATION_NOT_CONFIGURED' => 'Lokasi Madrasah Belum Diatur',
                    'LOCATION_OUT_OF_RANGE' => 'Lokasi Di Luar Area Madrasah',
                    default => 'Lokasi GPS Diperlukan',
                },
                'message' => $locationError['message'],
                'entityType' => null,
                'entityName' => null,
                'attendanceStatus' => null,
                'scanTime' => null,
            ], 422);
        }

        $result = $scanService->processScan($validated['qr_token'], $request->user());

        return response()->json($result, $result['httpStatus']);
    }

    public function verifyLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $setting = SchoolSetting::current();
        $radius = max(10, (int) ($setting->location_radius_meters ?: 100));

        if (! $setting->hasConfiguredLocation()) {
            return response()->json([
                'ok' => false,
                'status' => 'not_configured',
                'distanceMeters' => null,
                'radiusMeters' => $radius,
                'message' => 'Lokasi madrasah belum dikonfigurasi. Hubungi Super Admin untuk mengatur koordinat lokasi di Pengaturan.',
            ]);
        }

        $distance = (int) round((float) $setting->distanceMetersTo(
            (float) $validated['latitude'],
            (float) $validated['longitude'],
        ));

        if ($distance > $radius) {
            return response()->json([
                'ok' => false,
                'status' => 'out_of_range',
                'distanceMeters' => $distance,
                'radiusMeters' => $radius,
                'message' => "Lokasi Anda berada {$distance} m dari titik madrasah (batas radius {$radius} m). Petugas Piket hanya dapat mencatat presensi di area madrasah.",
            ]);
        }

        return response()->json([
            'ok' => true,
            'status' => 'ready',
            'distanceMeters' => $distance,
            'radiusMeters' => $radius,
            'message' => null,
        ]);
    }

    public function today(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();

        $scopeKey = ($user && $user->role === 'wali_kelas')
            ? 'wali:'.implode(',', $user->activeHomeroomClassIds())
            : 'all';
        $etag = md5($today.'|'.$scopeKey.'|'.Attendance::dailyVersion($today));

        $probe = response()->json(null);
        $probe->setEtag($etag);
        $probe->setPrivate();
        $probe->setMaxAge(0);
        $probe->headers->addCacheControlDirective('no-cache', true);

        // Zero-query 304 fast path when no attendance record changed for today.
        if ($probe->isNotModified($request)) {
            return $probe;
        }

        $response = response()->json([
            'today' => $today,
            'attendances' => $this->getTodayAttendances($today, $user),
        ]);
        $response->setEtag($etag);
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-cache', true);

        return $response;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getTodayAttendances(string $today, ?User $user = null): array
    {
        $query = Attendance::query()->where('date', $today);

        if ($user && $user->role === 'wali_kelas') {
            $classIds = $user->activeHomeroomClassIds();
            $studentIds = Student::query()
                ->whereIn('class_id', $classIds === [] ? [-1] : $classIds)
                ->pluck('id')
                ->all();

            $query->where('attendable_type', 'student')
                ->whereIn('attendable_id', $studentIds === [] ? [-1] : $studentIds);
        }

        return $query
            ->orderByDesc('last_scanned_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($a) => AttendanceSerializer::attendanceSummary($a))
            ->values()
            ->all();
    }
}
