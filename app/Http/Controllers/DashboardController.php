<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceRule;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AttendanceSerializer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();
        $activeYear = AcademicYear::current();
        $homeroomClassIds = $user ? $user->activeHomeroomClassIds() : [];
        $isWali = $user?->role === 'wali_kelas';

        $classesQuery = SchoolClass::query()->orderBy('level')->orderBy('name');
        if ($activeYear) {
            $classesQuery->where('academic_year_id', $activeYear->id);
        }
        if ($isWali) {
            $classesQuery->whereIn('id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        }
        $classes = $classesQuery->get();
        $visibleClassIds = $classes->pluck('id')->all();

        $studentsQuery = Student::query()
            ->where('is_active', true)
            ->orderBy('name');
        if ($isWali) {
            $studentsQuery->whereIn('class_id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        } elseif ($visibleClassIds !== []) {
            $studentsQuery->whereIn('class_id', $visibleClassIds);
        }
        $students = $studentsQuery->get();

        $teachers = $isWali
            ? collect()
            : Teacher::query()->where('is_active', true)->orderBy('name')->get();

        $attendanceQuery = Attendance::query()->where('date', $today);
        if ($isWali) {
            $studentIds = $students->pluck('id')->all();
            $attendanceQuery->where('attendable_type', 'student')
                ->whereIn('attendable_id', $studentIds === [] ? [-1] : $studentIds);
        }
        $todayAttendances = $attendanceQuery->orderByDesc('last_scanned_at')->orderByDesc('id')->get();

        return Inertia::render('DashboardPage', [
            'today' => $today,
            'teachers' => $teachers->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false))->values(),
            'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
            'students' => $students->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: false))->values(),
            'todayAttendances' => $todayAttendances->map(fn ($a) => AttendanceSerializer::attendanceSummary($a))->values(),
            'rules' => AttendanceRule::query()->orderBy('target_type')->orderBy('day_of_week')->get()->map(fn ($r) => AttendanceSerializer::rule($r))->values(),
            'todayHoliday' => ($holiday = Holiday::query()->activeOn($today)->first()) ? AttendanceSerializer::holiday($holiday) : null,
        ]);
    }
}
