<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceRule;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeachingScheduleService;
use App\Support\AttendanceSerializer;
use App\Support\ReportFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly TeachingScheduleService $teachingSchedule)
    {
    }

    public function daily(Request $request): Response
    {
        return $this->renderReport($request, 'daily');
    }

    public function logs(Request $request): Response
    {
        return $this->renderReport($request, 'logs');
    }

    public function monthly(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $isWali = $user->role === 'wali_kelas';
        $homeroomClassIds = $user->activeHomeroomClassIds();

        $selectedMonth = $this->sanitizeMonth((string) $request->query('month', ''), $now->format('Y-m'));
        $target = ! $isWali && $request->query('target') === 'teacher' ? 'teacher' : 'student';

        $classesQuery = SchoolClass::query()->with('homeroomTeacher')->orderBy('level')->orderBy('name');
        if ($isWali) {
            $classesQuery->whereIn('id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        }
        $classes = $classesQuery->get();

        $rawClassId = (string) $request->query('class_id', '');
        $defaultClassId = $isWali && $classes->first()?->id ? (string) $classes->first()->id : 'all';
        $selectedClassId = $rawClassId !== '' ? $rawClassId : $defaultClassId;
        if ($isWali && $selectedClassId !== 'all' && ! in_array((int) $selectedClassId, $homeroomClassIds, true)) {
            $selectedClassId = $defaultClassId;
        }

        $studentsQuery = Student::query()->orderBy('name');
        if ($isWali) {
            $studentsQuery->whereIn('class_id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        }
        if ($target === 'student' && $selectedClassId !== 'all' && ctype_digit($selectedClassId)) {
            $studentsQuery->where('class_id', (int) $selectedClassId);
        }
        $students = $target === 'student' ? $studentsQuery->get() : collect();

        $teachers = $isWali || $target !== 'teacher'
            ? collect()
            : Teacher::query()->orderBy('name')->get();

        $monthStart = CarbonImmutable::parse("{$selectedMonth}-01")->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();

        $attendancesQuery = Attendance::query()
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->where('attendable_type', $target)
            ->orderBy('date');
        if ($target === 'student' && ($isWali || ($selectedClassId !== 'all' && ctype_digit($selectedClassId)))) {
            $studentIds = $students->pluck('id')->all();
            $attendancesQuery->whereIn('attendable_id', $studentIds === [] ? [-1] : $studentIds);
        }
        $attendances = $attendancesQuery->get();

        $holidays = Holiday::query()
            ->overlapping($monthStart->toDateString(), $monthEnd->toDateString())
            ->orderBy('date')
            ->get();

        return Inertia::render('MonthlyReportPage', [
            'today' => $today,
            'filters' => [
                'month' => $selectedMonth,
                'target' => $target,
                'classId' => $selectedClassId,
            ],
            'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
            'teachers' => $teachers->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false, includeContact: false))->values(),
            'students' => $students->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: false, includeContact: false))->values(),
            'attendances' => $attendances->map(fn ($a) => AttendanceSerializer::attendanceSummary($a))->values(),
            'holidays' => $holidays->map(fn ($h) => AttendanceSerializer::holiday($h))->values(),
        ]);
    }

    public function exportMonthly(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);

        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $target = $request->query('target') === 'teacher' ? 'teacher' : 'student';
        $entityId = (int) $request->query('entity_id', 0);
        $month = $this->sanitizeMonth((string) $request->query('month', ''), $now->format('Y-m'));

        $allTeachersPdf = $target === 'teacher' && $format === 'pdf';

        if ($entityId <= 0 && ! $allTeachersPdf) {
            abort(404);
        }

        if ($user->role === 'wali_kelas') {
            if ($target === 'teacher') {
                abort(403, 'Wali kelas tidak dapat mengunduh rekap guru.');
            }
            $allowed = $user->activeHomeroomClassIds();
            $student = Student::query()->with('schoolClass')->findOrFail($entityId);
            if (! in_array($student->class_id, $allowed, true)) {
                abort(403, 'Siswa di luar perwalian Anda.');
            }
            $entity = $student;
        } else {
            $entity = $allTeachersPdf
                ? null
                : ($target === 'teacher'
                    ? Teacher::query()->findOrFail($entityId)
                    : Student::query()->with('schoolClass')->findOrFail($entityId));
        }

        // PDF rekap bulanan guru: semua guru aktif, satu halaman per guru (format ekspor portal Guru).
        if ($allTeachersPdf && $user->role !== 'wali_kelas') {
            $pages = ReportFormatter::teacherMonthlyPages($month);
            if ($pages === []) {
                $pages[] = [
                    'teacherId' => 0,
                    'title' => 'Riwayat Kehadiran Harian Guru',
                    'periodLabel' => 'Bulan: '.ReportFormatter::formatMonth($month),
                    'targetLabel' => 'Semua Guru',
                    'headers' => ['No', 'Tanggal', 'Masuk', 'Pulang', 'Status', 'Catatan'],
                    'rows' => [],
                    'summaryNote' => null,
                    'centerCols' => [0, 2, 3],
                    'rightCols' => [],
                ];
            }

            return ReportFormatter::downloadExport(
                setting: $setting,
                now: $now,
                format: 'pdf',
                baseFilename: "presensiqr-rekap-bulanan-guru-{$month}-{$now->format('Ymd_His')}",
                title: 'Riwayat Kehadiran Harian Guru',
                periodLabel: 'Bulan: '.ReportFormatter::formatMonth($month),
                targetLabel: 'Semua Guru',
                headers: [],
                rows: [],
                summaryRow: null,
                summaryNote: null,
                centerCols: [],
                rightCols: [],
                documentPages: $pages,
            );
        }

        $start = CarbonImmutable::parse("{$month}-01")->startOfMonth();
        $daysInMonth = $start->daysInMonth;
        $holidayDates = ReportFormatter::monthHolidayDates($start);
        $operationalDays = array_map('intval', $setting->operational_days ?? [1, 2, 3, 4, 5]);

        $records = Attendance::query()
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->where('attendable_type', $target)
            ->where('attendable_id', $entity->id)
            ->get()
            ->keyBy(fn (Attendance $rec) => $rec->date->format('Y-m-d'));

        $leading = $target === 'teacher' ? 2 : 3;
        $headers = ['No', 'Nama'];
        if ($target === 'student') {
            $headers[] = 'NISN';
        }
        $offDayCols = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayObj = $start->day($d);
            if (ReportFormatter::isNonWorkingDay($dayObj, $holidayDates, $operationalDays)) {
                $offDayCols[] = $leading + ($d - 1);
            }
            $headers[] = (string) $d;
        }
        if ($target === 'teacher') {
            array_push($headers, 'H', 'T', 'S', 'I', 'D', 'A', '%');
        } else {
            array_push($headers, 'H', 'T', 'S', 'I', 'A', '%');
        }

        $row = [1, $entity->name];
        if ($target === 'student') {
            $row[] = $entity->nisn ?: '-';
        }
        $counts = ['hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'dinas' => 0, 'alpa' => 0];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayObj = $start->day($d);
            $st = $records->get($dayObj->format('Y-m-d'))?->status;
            if ($st && isset($counts[$st])) {
                $counts[$st]++;
            }
            $isOff = ReportFormatter::isNonWorkingDay($dayObj, $holidayDates, $operationalDays);
            $row[] = ReportFormatter::matrixCode($st, $isOff);
        }
        $total = array_sum($counts);
        $present = $counts['hadir'] + $counts['terlambat'] + $counts['dinas'];
        $pct = $total > 0 ? round(($present / $total) * 100, 1).'%' : '0%';

        if ($target === 'teacher') {
            array_push($row, $counts['hadir'], $counts['terlambat'], $counts['sakit'], $counts['izin'], $counts['dinas'], $counts['alpa'], $pct);
        } else {
            array_push($row, $counts['hadir'], $counts['terlambat'], $counts['sakit'], $counts['izin'], $counts['alpa'], $pct);
        }

        $summaryLead = array_fill(0, $leading, '');
        $summaryLead[1] = 'Total';
        $summaryRow = array_merge($summaryLead, array_fill(0, $daysInMonth, ''));
        if ($target === 'teacher') {
            array_push($summaryRow, $counts['hadir'], $counts['terlambat'], $counts['sakit'], $counts['izin'], $counts['dinas'], $counts['alpa'], $pct);
        } else {
            array_push($summaryRow, $counts['hadir'], $counts['terlambat'], $counts['sakit'], $counts['izin'], $counts['alpa'], $pct);
        }

        $targetLabel = $entity->name;
        if ($target === 'teacher') {
            $targetLabel .= $entity->nip ? " (PegID {$entity->nip})" : '';
        } elseif ($entity->schoolClass) {
            $targetLabel .= " — {$entity->schoolClass->name}";
        }

        return ReportFormatter::downloadExport(
            setting: $setting,
            now: $now,
            format: $format,
            baseFilename: "presensiqr-rekap-bulanan-{$target}-{$entity->id}-{$now->format('Ymd_His')}",
            title: 'Matriks Kehadiran Bulanan',
            periodLabel: 'Bulan: '.ReportFormatter::formatMonth($month),
            targetLabel: $targetLabel,
            headers: $headers,
            rows: [$row],
            summaryRow: $summaryRow,
            summaryNote: null,
            centerCols: [],
            rightCols: [count($headers) - 1],
            homeroomSignatory: null,
            matrix: true,
            legend: ReportFormatter::matrixLegend($target === 'teacher'),
            offDayCols: $offDayCols,
        );
    }

    public function export(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);

        $type = 'daily';
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $target = $request->query('target') === 'teacher' ? 'teacher' : 'student';
        $date = $this->sanitizeDate((string) $request->query('date', ''), $now->toDateString());
        $dateObj = CarbonImmutable::parse($date, $timezone);
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        [$isOffDay] = $this->resolveOffDay($dateObj, $setting);
        $scheduledTeacherIds = $target === 'teacher' && ! $isOffDay
            ? $this->teachingSchedule->scheduledTeacherIds($dateObj)
            : [];

        if ($user->role === 'wali_kelas') {
            $allowed = $user->activeHomeroomClassIds();
            if ($target === 'teacher') {
                abort(403, 'Wali kelas tidak dapat mengekspor rekap guru.');
            }
            if ($classId && ! in_array($classId, $allowed, true)) {
                abort(403, 'Kelas di luar perwalian Anda.');
            }
            if (! $classId) {
                $classId = $allowed[0] ?? -1;
            }
        }

        $schoolClass = $classId ? SchoolClass::query()->with('homeroomTeacher')->find($classId) : null;
        $className = $schoolClass?->name ?? 'Semua Kelas';
        $homeroomSignatory = ($target === 'student' && $schoolClass)
            ? [
                'className' => $schoolClass->name,
                'name' => $schoolClass->homeroomTeacher?->name ?: '........................',
                'nip' => $schoolClass->homeroomTeacher?->nip ?: '',
            ]
            : null;

        $dataset = $this->buildExportDataset($target, $date, $classId, $scheduledTeacherIds, $isOffDay);

        return ReportFormatter::downloadExport(
            setting: $setting,
            now: $now,
            format: $format,
            baseFilename: "presensiqr-{$type}-{$target}-{$now->format('Ymd_His')}",
            title: $dataset['title'],
            periodLabel: $dataset['periodLabel'],
            targetLabel: $target === 'teacher' ? 'Guru' : "Siswa ({$className})",
            headers: $dataset['headers'],
            rows: $dataset['rows'],
            summaryRow: $dataset['summaryRow'],
            summaryNote: $dataset['summaryNote'],
            centerCols: $dataset['centerCols'],
            rightCols: $dataset['rightCols'],
            homeroomSignatory: $homeroomSignatory,
        );
    }

    private function renderReport(Request $request, string $tab): Response
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $isWali = $user->role === 'wali_kelas';
        $homeroomClassIds = $user->activeHomeroomClassIds();
        $canViewLogs = in_array($user->role, ['admin', 'kepala_madrasah'], true);
        $effectiveTab = $tab === 'logs' && ! $canViewLogs ? 'daily' : $tab;

        $selectedDate = $this->sanitizeDate((string) $request->query('date', ''), $today);
        $selectedDateObj = CarbonImmutable::parse($selectedDate, $timezone);
        $target = ! $isWali && $request->query('target') === 'teacher' ? 'teacher' : 'student';
        [$isOffDay, $offDayName] = $this->resolveOffDay($selectedDateObj, $setting);
        $actionsLocked = AttendanceRule::isActionWindowLocked($selectedDate, $target, $setting, $now);
        $scheduledTeacherIds = $target === 'teacher' && ! $isOffDay
            ? $this->teachingSchedule->scheduledTeacherIds($selectedDateObj)
            : [];

        $classesQuery = SchoolClass::query()->with('homeroomTeacher')->orderBy('level')->orderBy('name');
        if ($isWali) {
            $classesQuery->whereIn('id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        }
        $classes = $classesQuery->get();

        $rawClassId = (string) $request->query('class_id', '');
        $selectedClassId = $rawClassId !== ''
            ? $rawClassId
            : ($classes->first()?->id ? (string) $classes->first()->id : 'all');
        if ($isWali && $selectedClassId !== 'all' && ! in_array((int) $selectedClassId, $homeroomClassIds, true)) {
            $selectedClassId = $classes->first()?->id ? (string) $classes->first()->id : 'all';
        }

        $studentsQuery = Student::query()->orderBy('name');
        if ($isWali) {
            $studentsQuery->whereIn('class_id', $homeroomClassIds === [] ? [-1] : $homeroomClassIds);
        }
        if ($target === 'student' && $selectedClassId !== 'all' && ctype_digit($selectedClassId)) {
            $studentsQuery->where('class_id', (int) $selectedClassId);
        }
        $students = $target === 'student' ? $studentsQuery->get() : collect();

        $teachers = $isWali || $target !== 'teacher'
            ? collect()
            : Teacher::query()->orderBy('name')->get();

        if ($effectiveTab === 'logs') {
            $attendances = collect();
        } else {
            $attendancesQuery = Attendance::query()
                ->where('date', $selectedDate)
                ->where('attendable_type', $target)
                ->orderByDesc('date')
                ->orderBy('id');

            $entityIds = ($target === 'teacher' ? $teachers : $students)->pluck('id')->all();
            $attendancesQuery->whereIn('attendable_id', $entityIds === [] ? [-1] : $entityIds);

            $attendances = $attendancesQuery->get();
        }

        $logs = ($effectiveTab === 'logs' && $canViewLogs)
            ? AttendanceLog::query()->with('actor')->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get()
            : collect();

        return Inertia::render('ReportsPage', [
            'activeReportTab' => $effectiveTab,
            'today' => $today,
            'actionsLocked' => $actionsLocked,
            'filters' => [
                'date' => $selectedDate,
                'target' => $target,
                'classId' => $selectedClassId,
            ],
            'isOffDay' => $isOffDay,
            'offDayName' => $offDayName,
            'scheduledTeacherIds' => $scheduledTeacherIds,
            'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
            'teachers' => $teachers->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false, includeContact: false))->values(),
            'students' => $students->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: false, includeContact: false))->values(),
            'attendances' => $attendances->map(fn ($a) => AttendanceSerializer::attendanceSummary($a))->values(),
            'logs' => $logs->map(fn ($l) => AttendanceSerializer::log($l))->values(),
        ]);
    }

    /**
     * @return array{
     *   title: string,
     *   periodLabel: string,
     *   headers: list<string>,
     *   rows: list<list<string|int>>,
     *   summaryRow: ?list<string|int>,
     *   summaryNote: ?string,
     *   centerCols: list<int>,
     *   rightCols: list<int>,
     * }
     */
    private function buildExportDataset(
        string $target,
        string $date,
        ?int $classId,
        array $scheduledTeacherIds = [],
        bool $isOffDay = false,
    ): array {
        if ($target === 'teacher') {
            $entities = Teacher::query()->where('is_active', true)->orderBy('name')->get();
        } else {
            $q = Student::query()->with('schoolClass')->where('is_active', true)->orderBy('name');
            if ($classId) {
                $q->where('class_id', $classId);
            }
            $entities = $q->get();
        }

        $ids = $entities->pluck('id')->all();

        $attMap = Attendance::query()
            ->where('date', $date)
            ->where('attendable_type', $target)
            ->whereIn('attendable_id', $ids === [] ? [-1] : $ids)
            ->get()
            ->keyBy('attendable_id');

        $headers = $target === 'teacher'
            ? ['No', 'Nama Guru', 'Jabatan', 'Masuk', 'Pulang', 'Status', 'Catatan']
            : ['No', 'Nama Siswa', 'NISN', 'L/P', 'Kelas', 'Masuk', 'Pulang', 'Status', 'Catatan'];

        $counts = [
            'hadir' => 0,
            'terlambat' => 0,
            'sakit' => 0,
            'izin' => 0,
            'dinas' => 0,
            'alpa' => 0,
            'belum' => 0,
            'tidak_ada_jadwal' => 0,
            'libur' => 0,
        ];
        $rows = [];
        foreach ($entities as $idx => $entity) {
            $att = $attMap->get($entity->id);
            $hasTeachingSchedule = $target !== 'teacher'
                || in_array((int) $entity->id, $scheduledTeacherIds, true);
            $statusLabel = ReportFormatter::statusLabel($att?->status);

            if ($att && isset($counts[$att->status])) {
                $counts[$att->status]++;
            } elseif ($isOffDay) {
                $counts['libur']++;
                $statusLabel = 'Libur';
            } elseif ($target === 'teacher' && ! $hasTeachingSchedule) {
                $counts['tidak_ada_jadwal']++;
                $statusLabel = 'Tidak Ada Jadwal';
            } else {
                $counts['belum']++;
            }

            if ($target === 'teacher') {
                $rows[] = [
                    $idx + 1,
                    $entity->name,
                    $entity->positionLabel(),
                    $att?->check_in ?: '-',
                    $att?->check_out ?: '-',
                    $statusLabel,
                    $att?->notes ?: '-',
                ];
            } else {
                $rows[] = [
                    $idx + 1,
                    $entity->name,
                    $entity->nisn ?: '-',
                    $entity->gender ?: '-',
                    $entity->schoolClass?->name ?? '-',
                    $att?->check_in ?: '-',
                    $att?->check_out ?: '-',
                    $statusLabel,
                    $att?->notes ?: '-',
                ];
            }
        }

        $summaryParts = [
            'Hadir: '.$counts['hadir'],
            'Terlambat: '.$counts['terlambat'],
            'Sakit: '.$counts['sakit'],
            'Izin: '.$counts['izin'],
        ];
        if ($target === 'teacher') {
            $summaryParts[] = 'Dinas Luar: '.$counts['dinas'];
        }
        if ($counts['libur'] > 0) {
            $summaryParts[] = 'Libur: '.$counts['libur'];
        }
        $summaryParts[] = 'Alpa: '.$counts['alpa'];
        if ($target === 'teacher') {
            $summaryParts[] = 'Tidak Ada Jadwal: '.$counts['tidak_ada_jadwal'];
        }
        $summaryParts[] = 'Belum Absen: '.$counts['belum'];

        return [
            'title' => 'Riwayat Kehadiran Harian',
            'periodLabel' => 'Tanggal: '.ReportFormatter::formatDate($date),
            'headers' => $headers,
            'rows' => $rows,
            'summaryRow' => null,
            'summaryNote' => 'Rekap Harian — '.implode(' · ', $summaryParts),
            'centerCols' => $target === 'teacher' ? [0, 3, 4] : [0, 3, 5, 6],
            'rightCols' => [],
        ];
    }

    /**
     * Hari libur (nasional/sekolah) atau hari non-operasional dianggap hari libur.
     *
     * @return array{0: bool, 1: ?string}
     */
    private function resolveOffDay(CarbonImmutable $date, SchoolSetting $setting): array
    {
        $holiday = Holiday::query()->activeOn($date->toDateString())->first();
        $operationalDays = array_map('intval', $setting->operational_days ?? [1, 2, 3, 4, 5]);
        $isOffDay = $holiday !== null || ! in_array($date->dayOfWeekIso, $operationalDays, true);

        return [$isOffDay, $holiday?->name];
    }

    private function sanitizeDate(string $value, string $fallback): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : $fallback;
    }

    private function sanitizeMonth(string $value, string $fallback): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $value) ? $value : $fallback;
    }
}
