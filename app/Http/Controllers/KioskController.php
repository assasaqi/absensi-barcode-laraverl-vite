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

        $teachers = Teacher::query()->orderBy('name')->get();
        $classes = SchoolClass::query()->orderBy('name')->get();
        $students = Student::query()->orderBy('name')->get();
        $attendances = $this->getTodayAttendances($today, $request->user());

        return Inertia::render('KioskPage', [
            'today' => $today,
            // Never expose qrToken to Kiosk UI
            'teachers' => $teachers->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false))->values(),
            'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
            'students' => $students->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: false))->values(),
            'todayAttendances' => $attendances,
        ]);
    }

    public function scan(Request $request, AttendanceScanService $scanService): JsonResponse
    {
        $validated = $request->validate([
            'qr_token' => ['required', 'string', 'max:128'],
        ]);

        $result = $scanService->processScan($validated['qr_token'], $request->user());

        return response()->json($result, $result['httpStatus']);
    }

    public function today(Request $request): JsonResponse
    {
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();

        $response = response()->json([
            'today' => $today,
            'attendances' => $this->getTodayAttendances($today, $request->user()),
        ]);

        $response->setEtag(md5((string) $response->getContent()));
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-cache', true);

        if ($response->isNotModified($request)) {
            return $response;
        }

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
