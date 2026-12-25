<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use App\Models\TeacherPicketSchedule;
use App\Models\TeachingSchedule;
use App\Models\User;
use App\Services\QrCardImageService;
use App\Support\AttendanceSerializer;
use App\Support\ReportFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuruPortalController extends Controller
{
    public function daily(Request $request): Response
    {
        return $this->renderPortal($request, 'daily');
    }

    public function schedule(Request $request): Response
    {
        return $this->renderPortal($request, 'schedule');
    }

    /**
     * Halaman cetak kartu QR milik guru yang sedang masuk.
     */
    public function card(Request $request): Response
    {
        $teacher = $this->resolveTeacher($request->user());

        return Inertia::render('GuruCardPage', [
            'teacher' => AttendanceSerializer::teacher($teacher, includeQrToken: false),
        ]);
    }

    /**
     * Kartu QR guru dalam format JPG atau PNG (inline untuk pratinjau, attachment untuk unduhan).
     */
    public function cardImage(Request $request, string $format, QrCardImageService $cardImages): \Illuminate\Http\Response
    {
        if (! in_array($format, ['jpg', 'png'], true)) {
            abort(404);
        }

        $teacher = $this->resolveTeacher($request->user());
        $schoolName = (string) (SchoolSetting::current()->name ?? '');

        $card = [
            'name' => $teacher->name,
            'identifier' => $teacher->nip ? "PegID {$teacher->nip}" : 'Guru',
            'sub' => $teacher->positionLabel(),
            'token' => (string) $teacher->qr_token,
            'badge' => 'KARTU GURU',
        ];

        $image = $format === 'png'
            ? $cardImages->renderPng($card, $schoolName)
            : $cardImages->render($card, $schoolName);

        $slug = Str::slug($teacher->name) ?: 'guru-'.$teacher->id;
        $filename = "kartu-qr-guru-{$slug}.{$format}";
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($image, 200, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/jpeg',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($image),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function export(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $teacher = $this->resolveTeacher($user);
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);

        $type = 'daily';
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $month = $this->sanitizeMonth((string) $request->query('month', ''), $now->format('Y-m'));

        $dataset = ReportFormatter::teacherMonthlyDataset($teacher, $month);

        return ReportFormatter::downloadExport(
            setting: $setting,
            now: $now,
            format: $format,
            baseFilename: "presensi-guru-{$type}-{$now->format('Ymd_His')}",
            title: $dataset['title'],
            periodLabel: $dataset['periodLabel'],
            targetLabel: $teacher->name.($teacher->nip ? " (PegID {$teacher->nip})" : ''),
            headers: $dataset['headers'],
            rows: $dataset['rows'],
            summaryRow: null,
            summaryNote: $dataset['summaryNote'],
            centerCols: $dataset['centerCols'],
            rightCols: $dataset['rightCols'],
        );
    }

    private function renderPortal(Request $request, string $tab): Response
    {
        /** @var User $user */
        $user = $request->user();
        $teacher = $this->resolveTeacher($user);
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $todayHoliday = Holiday::query()->activeOn($today)->first();
        $operationalDays = array_map('intval', $setting->operational_days ?? [1, 2, 3, 4, 5]);
        $isTodayOff = $todayHoliday !== null || ! in_array($now->dayOfWeekIso, $operationalDays, true);

        $selectedMonth = $this->sanitizeMonth((string) $request->query('month', ''), $now->format('Y-m'));

        $monthStart = CarbonImmutable::parse("{$selectedMonth}-01")->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();

        $todayAttendance = Attendance::query()
            ->where('attendable_type', 'teacher')
            ->where('attendable_id', $teacher->id)
            ->where('date', $today)
            ->first();

        $monthAttendances = Attendance::query()
            ->where('attendable_type', 'teacher')
            ->where('attendable_id', $teacher->id)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderByDesc('date')
            ->get();

        $teachingSchedules = TeachingSchedule::query()
            ->where('teacher_id', $teacher->id)
            ->orderBy('day_of_week')
            ->orderBy('id')
            ->get()
            ->map(fn (TeachingSchedule $row): array => [
                'id' => $row->id,
                'dayOfWeek' => $row->day_of_week,
                'mapel' => $row->mapel,
                'kelas' => $row->kelas ?? '',
                'jamKe' => $row->jam_ke ?? '',
                'keterangan' => $row->keterangan ?? '',
            ])
            ->values();

        $picketSchedules = TeacherPicketSchedule::query()
            ->where('teacher_id', $teacher->id)
            ->orderBy('day_of_week')
            ->get()
            ->map(fn (TeacherPicketSchedule $row): array => [
                'id' => $row->id,
                'dayOfWeek' => $row->day_of_week,
            ])
            ->values();

        return Inertia::render('GuruPage', [
            'activeReportTab' => $tab,
            'teachingSchedules' => $teachingSchedules,
            'picketSchedules' => $picketSchedules,
            'today' => $today,
            'isTodayOff' => $isTodayOff,
            'todayHolidayName' => $todayHoliday?->name,
            'teacher' => AttendanceSerializer::teacher($teacher, includeQrToken: false),
            'filters' => [
                'month' => $selectedMonth,
            ],
            'todayAttendance' => $todayAttendance ? AttendanceSerializer::attendanceSummary($todayAttendance) : null,
            'monthAttendances' => $monthAttendances->map(fn ($a) => AttendanceSerializer::attendanceSummary($a))->values(),
        ]);
    }

    private function resolveTeacher(User $user): Teacher
    {
        $teacher = $user->teacher;
        if (! $teacher) {
            abort(403, 'Akun guru belum dihubungkan dengan data guru.');
        }

        return $teacher;
    }

    private function sanitizeMonth(string $value, string $fallback): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $value) ? $value : $fallback;
    }
}
