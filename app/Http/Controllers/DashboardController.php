<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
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
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();
        $activeYear = AcademicYear::current();
        $homeroomClassIds = $user->activeHomeroomClassIds();
        $isWali = $user->role === 'wali_kelas';

        $classesQuery = SchoolClass::query()
            ->select(['id', 'academic_year_id', 'name', 'level', 'homeroom_teacher_id'])
            ->orderBy('level')
            ->orderBy('name');
        if ($activeYear) {
            $classesQuery->where('academic_year_id', $activeYear->id);
        }
        if ($isWali) {
            $classesQuery->whereIn('id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        }
        $classes = $classesQuery->get();
        $visibleClassIds = $classes->pluck('id')->all();

        $studentsCountQuery = Student::query()->where('is_active', true);
        if ($isWali) {
            $studentsCountQuery->whereIn('class_id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        } elseif ($visibleClassIds !== []) {
            $studentsCountQuery->whereIn('class_id', $visibleClassIds);
        }
        $totalStudents = $studentsCountQuery->count();

        $totalTeachers = $isWali
            ? 0
            : Teacher::query()->where('is_active', true)->count();

        $attendanceQuery = Attendance::query()->where('date', $today);
        if ($isWali) {
            $scopedStudentIds = Student::query()
                ->where('is_active', true)
                ->whereIn('class_id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds)
                ->pluck('id')
                ->all();
            $attendanceQuery->where('attendable_type', 'student')
                ->whereIn('attendable_id', $scopedStudentIds === [] ? [-1] : $scopedStudentIds);
        }
        $todayAttendances = $attendanceQuery
            ->orderByDesc('last_scanned_at')
            ->orderByDesc('id')
            ->get();

        $attendedTeacherIds = $isWali
            ? []
            : $todayAttendances
                ->where('attendable_type', 'teacher')
                ->pluck('attendable_id')
                ->unique()
                ->values()
                ->all();

        $attendedStudentIds = $todayAttendances
            ->where('attendable_type', 'student')
            ->pluck('attendable_id')
            ->unique()
            ->values()
            ->all();

        $teachers = $attendedTeacherIds === []
            ? collect()
            : Teacher::query()
                ->select(['id', 'name', 'position', 'is_active'])
                ->whereIn('id', $attendedTeacherIds)
                ->get();

        $students = $attendedStudentIds === []
            ? collect()
            : Student::query()
                ->select(['id', 'name', 'gender', 'class_id', 'is_active'])
                ->whereIn('id', $attendedStudentIds)
                ->get();

        return Inertia::render('DashboardPage', [
            'today' => $today,
            'totalTeachers' => $totalTeachers,
            'totalStudents' => $totalStudents,
            'teachers' => $teachers->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false, includeContact: false))->values(),
            'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
            'students' => $students->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: false, includeContact: false))->values(),
            'todayAttendances' => $todayAttendances->map(fn ($a) => AttendanceSerializer::attendanceSummary($a))->values(),
            'todayHoliday' => ($holiday = Holiday::query()->activeOn($today)->first()) ? AttendanceSerializer::holiday($holiday) : null,
        ]);
    }
}
