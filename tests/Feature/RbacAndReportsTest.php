<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeachingSchedule;
use App\Models\User;
use App\Services\GenerateAlpaService;
use App\Services\TeachingScheduleService;
use App\Support\ReportFormatter;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class RbacAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $piket;

    private User $wali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->piket = User::query()->where('role', 'piket')->firstOrFail();
        $this->wali = User::query()->where('role', 'wali_kelas')->firstOrFail();
    }

    public function test_piket_access_is_limited_to_dashboard_kiosk_reports_recap_and_picket_schedule(): void
    {
        $this->actingAs($this->piket);

        // Menu yang tersedia untuk Petugas Piket: Dashboard, Pemindai QR,
        // Riwayat Guru, Riwayat Siswa, Rekap Jadwal Mengajar, dan Jadwal Piket.
        $this->get('/dashboard')->assertOk();
        $this->get('/kiosk')->assertOk();
        $this->get('/reports/daily')->assertOk();
        $this->get('/reports/daily?target=teacher')->assertOk();
        $this->get('/reports/daily?target=student')->assertOk();
        $this->get('/reports/export?type=daily&target=teacher&format=pdf')->assertOk();
        $this->get('/teaching-schedules/recap')->assertOk();
        $this->get('/picket-schedules')->assertOk();
        $this->getJson('/api/attendance/today')->assertOk();

        // Laporan bulanan, audit log, Data Master, Kartu QR, dan Pengaturan tidak boleh diakses.
        $this->get('/reports/logs')->assertForbidden();
        $this->get('/reports/monthly')->assertForbidden();
        $this->get('/reports/monthly/export?target=teacher&format=pdf')->assertForbidden();
        $this->get('/teaching-schedules')->assertForbidden();
        $this->get('/students')->assertForbidden();
        $this->post('/students', [
            'nisn' => '9988776655',
            'name' => 'Siswa Ditolak Piket',
            'gender' => 'L',
            'class_id' => 1,
        ])->assertForbidden();
        $this->get('/teachers')->assertForbidden();
        $this->post('/teachers', [
            'name' => 'Guru Ditolak Piket',
        ])->assertForbidden();
        $this->get('/classes')->assertForbidden();
        $this->post('/classes', [
            'name' => 'Kelas Ditolak',
            'level' => 7,
        ])->assertForbidden();
        $this->get('/cards')->assertForbidden();
        $this->get('/cards/export-pdf?target=student')->assertForbidden();
        $this->get('/settings/school')->assertForbidden();
        $this->get('/settings/users')->assertForbidden();
        $this->get('/academic-years')->assertForbidden();
        $this->get('/attendance-rules')->assertForbidden();
        $this->get('/holidays')->assertForbidden();
    }

    public function test_piket_can_manage_teacher_and_student_attendance_actions(): void
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-05 08:00:00', $timezone));

        try {
            $this->actingAs($this->piket);

            $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
            $student = Student::query()->where('is_active', true)->firstOrFail();

            // Petugas piket dapat menginput ketidakhadiran guru dan siswa seperti admin.
            $this->post('/attendances/manual', [
                'date' => '2026-08-05',
                'attendable_type' => 'teacher',
                'attendable_id' => $teacher->id,
                'status' => 'izin',
                'notes' => 'Izin guru dari piket',
            ])->assertRedirect()->assertSessionHas('success');
            $this->post('/attendances/manual', [
                'date' => '2026-08-05',
                'attendable_type' => 'student',
                'attendable_id' => $student->id,
                'status' => 'sakit',
                'notes' => 'Sakit dari piket',
            ])->assertRedirect()->assertSessionHas('success');

            $teacherAttendance = Attendance::query()
                ->where('date', '2026-08-05')
                ->where('attendable_type', 'teacher')
                ->where('attendable_id', $teacher->id)
                ->firstOrFail();
            $studentAttendance = Attendance::query()
                ->where('date', '2026-08-05')
                ->where('attendable_type', 'student')
                ->where('attendable_id', $student->id)
                ->firstOrFail();

            $this->assertSame('izin', $teacherAttendance->status);
            $this->assertSame($this->piket->id, (int) $teacherAttendance->recorded_by);
            $this->assertDatabaseHas('attendance_logs', [
                'attendance_id' => $teacherAttendance->id,
                'actor_id' => $this->piket->id,
                'action' => 'manual_create',
            ]);
            $this->assertSame('sakit', $studentAttendance->status);
            $this->assertSame($this->piket->id, (int) $studentAttendance->recorded_by);
            $this->assertDatabaseHas('attendance_logs', [
                'attendance_id' => $studentAttendance->id,
                'actor_id' => $this->piket->id,
                'action' => 'manual_create',
            ]);

            // Petugas piket dapat mengoreksi status, jam, dan catatan kehadiran.
            $this->put("/attendances/{$teacherAttendance->id}", [
                'status' => 'dinas',
                'check_in' => null,
                'check_out' => null,
                'notes' => 'Rapat dinas dari piket',
                'reason' => 'Koreksi piket guru',
            ])->assertRedirect()->assertSessionHas('success');
            $this->put("/attendances/{$studentAttendance->id}", [
                'status' => 'izin',
                'check_in' => null,
                'check_out' => null,
                'notes' => 'Izin keluarga dari piket',
                'reason' => 'Koreksi piket siswa',
            ])->assertRedirect()->assertSessionHas('success');

            $teacherAttendance->refresh();
            $studentAttendance->refresh();
            $this->assertSame('dinas', $teacherAttendance->status);
            $this->assertNull($teacherAttendance->check_in);
            $this->assertSame('Rapat dinas dari piket', $teacherAttendance->notes);
            $this->assertSame($this->piket->id, (int) $teacherAttendance->updated_by);
            $this->assertDatabaseHas('attendance_logs', [
                'attendance_id' => $teacherAttendance->id,
                'actor_id' => $this->piket->id,
                'action' => 'admin_correction',
                'reason' => 'Koreksi piket guru',
            ]);
            $this->assertSame('izin', $studentAttendance->status);
            $this->assertSame('Izin keluarga dari piket', $studentAttendance->notes);
            $this->assertSame($this->piket->id, (int) $studentAttendance->updated_by);
            $this->assertDatabaseHas('attendance_logs', [
                'attendance_id' => $studentAttendance->id,
                'actor_id' => $this->piket->id,
                'action' => 'admin_correction',
                'reason' => 'Koreksi piket siswa',
            ]);

            // Edit catatan saja tetap didukung untuk Petugas Piket.
            $this->patch("/attendances/{$teacherAttendance->id}/notes", [
                'notes' => 'Catatan guru diperbarui piket',
            ])->assertRedirect()->assertSessionHas('success');
            $this->assertSame('Catatan guru diperbarui piket', $teacherAttendance->fresh()->notes);
            $this->assertDatabaseHas('attendance_logs', [
                'attendance_id' => $teacherAttendance->id,
                'actor_id' => $this->piket->id,
                'action' => 'admin_correction',
                'reason' => 'Edit catatan kehadiran',
            ]);

            // Catatan wajib tetap divalidasi untuk status Sakit/Izin/Dinas.
            $this->put("/attendances/{$studentAttendance->id}", [
                'status' => 'sakit',
                'notes' => '',
                'reason' => 'Uji validasi catatan',
            ])->assertSessionHasErrors('notes');
            $this->assertSame('izin', $studentAttendance->fresh()->status);

            // Penutupan alpa otomatis tetap khusus Super Admin.
            $this->post('/attendances/generate-absent', ['date' => '2026-08-05'])->assertForbidden();
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_wali_kelas_is_strictly_scoped_to_homeroom_class_including_cards(): void
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-05 08:00:00', $timezone));

        try {
            $this->actingAs($this->wali);

            $this->get('/teachers')->assertForbidden();
            $this->get('/kiosk')->assertForbidden();
            $this->get('/reports/daily')->assertOk();
            $this->get('/reports/monthly')->assertOk();
            $this->get('/reports/monthly?target=teacher')->assertOk();
            $this->get('/reports/logs')->assertForbidden();
            $this->get('/cards')->assertOk();

            // Find student in VII-A (homeroom) vs VIII-B (other class)
            $class7A = SchoolClass::query()->where('name', 'VII-A')->firstOrFail();
            $class8B = SchoolClass::query()->where('name', 'VIII-B')->firstOrFail();

            $student7A = Student::query()->where('class_id', $class7A->id)->where('is_active', true)->firstOrFail();
            $student8B = Student::query()->where('class_id', $class8B->id)->where('is_active', true)->firstOrFail();

            // Cannot submit dinas
            $this->post('/attendances/manual', [
                'date' => '2026-08-05',
                'attendable_type' => 'student',
                'attendable_id' => $student7A->id,
                'status' => 'dinas',
            ])->assertForbidden();

            // Cannot submit student in VIII-B
            $this->post('/attendances/manual', [
                'date' => '2026-08-05',
                'attendable_type' => 'student',
                'attendable_id' => $student8B->id,
                'status' => 'sakit',
            ])->assertForbidden();

            // Can submit Sakit for student in VII-A
            $this->post('/attendances/manual', [
                'date' => '2026-08-05',
                'attendable_type' => 'student',
                'attendable_id' => $student7A->id,
                'status' => 'sakit',
                'notes' => 'Demam tinggi',
            ])->assertRedirect();

            $this->assertDatabaseHas('attendances', [
                'date' => '2026-08-05',
                'attendable_type' => 'student',
                'attendable_id' => $student7A->id,
                'status' => 'sakit',
            ]);

            // Cannot export teachers or VIII-B reports/cards
            $this->get('/reports/export?type=daily&target=teacher&format=xlsx')->assertForbidden();
            $this->get("/reports/export?type=daily&target=student&class_id={$class8B->id}&format=xlsx")->assertForbidden();
            $this->get('/cards/export-pdf?target=teacher')->assertForbidden();
            $this->get("/cards/export-pdf?target=student&class_id={$class8B->id}")->assertForbidden();

            // Rekap bulanan: guru & siswa kelas lain ditolak, siswa perwalian sendiri boleh diunduh
            $teacher = Teacher::query()->firstOrFail();
            $this->get("/reports/monthly/export?target=teacher&entity_id={$teacher->id}&format=pdf")->assertForbidden();
            $this->get("/reports/monthly/export?target=student&entity_id={$student8B->id}&format=xlsx")->assertForbidden();
            $ownMonthlyPdf = $this->get("/reports/monthly/export?target=student&entity_id={$student7A->id}&format=pdf");
            $ownMonthlyPdf->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $ownMonthlyPdf->headers->get('Content-Type'));

            // CAN export cards PDF for own homeroom class VII-A
            $ownCardsPdf = $this->get("/cards/export-pdf?target=student&class_id={$class7A->id}");
            $ownCardsPdf->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $ownCardsPdf->headers->get('Content-Type'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_kiosk_and_dashboard_do_not_expose_qr_tokens(): void
    {
        $this->actingAs($this->piket);
        $kioskResponse = $this->get('/kiosk');
        $kioskResponse->assertOk();
        $this->assertStringNotContainsString('TCH-', $kioskResponse->getContent());
        $this->assertStringNotContainsString('STD-', $kioskResponse->getContent());

        $dashboardResponse = $this->get('/dashboard');
        $dashboardResponse->assertOk();
        $this->assertStringNotContainsString('TCH-', $dashboardResponse->getContent());
        $this->assertStringNotContainsString('STD-', $dashboardResponse->getContent());
    }

    public function test_import_excel_rejects_unknown_class_without_silent_fallback(): void
    {
        $this->actingAs($this->admin);

        $csvContent = implode("\n", [
            'NISN,Nama Lengkap,Gender (L/P),Nama Kelas,No HP Orang Tua',
            '9988776601,Siswa Valid Baru,L,VII-A,081234500001',
            '9988776602,Siswa Kelas Typo,P,KELAS-GAIB,081234500002',
        ]);
        $file = UploadedFile::fake()->createWithContent('students.csv', $csvContent);

        $this->post('/import-excel/students', ['file' => $file])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('students', ['nisn' => '9988776601', 'name' => 'Siswa Valid Baru']);
        $this->assertDatabaseMissing('students', ['nisn' => '9988776602']);
    }

    public function test_admin_can_manage_users_kiosk_pin_and_school_logo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        // Sandi < 8 karakter dan PIN < 6 digit ditolak
        $this->post('/users', [
            'name' => 'Piket Lemah',
            'username' => '50202062186098',
            'role' => 'piket',
            'password' => '1234567',
            'kiosk_pin' => '1234',
        ])->assertSessionHasErrors(['password', 'kiosk_pin']);

        // Create a new Piket user with custom Kiosk PIN (min. 6 digit)
        $this->post('/users', [
            'name' => 'Piket Sore',
            'username' => '50202062186099',
            'role' => 'piket',
            'password' => 'secret123',
            'kiosk_pin' => '567890',
        ])->assertRedirect();

        $newUser = User::query()->where('username', '50202062186099')->firstOrFail();
        $this->assertNotNull($newUser->kiosk_pin_hash);

        // Admin cannot deactivate self
        $this->post("/users/{$this->admin->id}/toggle-active")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->is_active);

        // Admin can toggle another user
        $this->post("/users/{$newUser->id}/toggle-active")->assertRedirect();
        $this->assertFalse($newUser->fresh()->is_active);

        // Reject SVG upload for school logo
        $svg = UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml');
        $this->post('/settings/school/logo', ['logo' => $svg])->assertSessionHasErrors('logo');

        // Accept valid PNG upload for school logo
        $png = UploadedFile::fake()->image('logo.png', 120, 120);
        $this->post('/settings/school/logo', ['logo' => $png])->assertRedirect()->assertSessionHas('success');
        $setting = SchoolSetting::current();
        $this->assertNotNull($setting->logo_path);
        Storage::disk('public')->assertExists($setting->logo_path);
    }

    public function test_admin_can_create_holiday_range_and_services_skip_every_date_in_range(): void
    {
        $this->actingAs($this->admin);

        $this->post('/holidays', [
            'date' => '2026-09-14',
            'end_date' => '2026-09-16',
            'name' => 'Libur Khusus',
            'description' => 'Uji rentang hari libur',
            'is_national' => false,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('holidays', [
            'date' => '2026-09-14',
            'end_date' => '2026-09-16',
            'name' => 'Libur Khusus',
        ]);

        // Rentang yang beririsan dengan hari libur lain ditolak.
        $this->post('/holidays', [
            'date' => '2026-09-16',
            'end_date' => '2026-09-18',
            'name' => 'Hari Libur Bentrok',
        ])->assertSessionHasErrors('date');
        $this->assertDatabaseMissing('holidays', ['name' => 'Hari Libur Bentrok']);

        // Tanggal berakhir tidak boleh sebelum tanggal mulai.
        $this->post('/holidays', [
            'date' => '2026-09-22',
            'end_date' => '2026-09-21',
            'name' => 'Tanggal Terbalik',
        ])->assertSessionHasErrors('end_date');

        $alpa = app(GenerateAlpaService::class)->generateForDate('2026-09-15', $this->admin->id);
        $this->assertTrue($alpa['skipped']);
        $this->assertSame(0, $alpa['createdCount']);

        $monthHolidays = \App\Support\ReportFormatter::monthHolidayDates(CarbonImmutable::parse('2026-09-01'));
        $this->assertTrue($monthHolidays['2026-09-14'] ?? false);
        $this->assertTrue($monthHolidays['2026-09-15'] ?? false);
        $this->assertTrue($monthHolidays['2026-09-16'] ?? false);
        $this->assertArrayNotHasKey('2026-09-17', $monthHolidays);
    }

    public function test_generate_alpa_service_skips_holidays_and_weekends_and_creates_auto_alpa(): void
    {
        $allActiveTeacherIds = Teacher::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->mock(TeachingScheduleService::class)
            ->shouldReceive('scheduledTeacherIds')
            ->andReturn($allActiveTeacherIds);

        /** @var GenerateAlpaService $service */
        $service = app(GenerateAlpaService::class);

        $holiday = $service->generateForDate('2026-08-17', $this->admin->id);
        $this->assertTrue($holiday['skipped']);
        $this->assertSame(0, $holiday['createdCount']);

        $sunday = $service->generateForDate('2026-08-09', $this->admin->id);
        $this->assertTrue($sunday['skipped']);
        $this->assertSame(0, $sunday['createdCount']);

        // Operational Wednesday 2026-08-12 with no records yet -> 4 active teachers + 8 active students = 12
        $workday = $service->generateForDate('2026-08-12', $this->admin->id);
        $this->assertFalse($workday['skipped']);
        $this->assertSame(12, $workday['createdCount']);
        $this->assertSame(12, Attendance::query()->whereDate('date', '2026-08-12')->where('status', 'alpa')->count());
        $this->assertSame(12, \App\Models\AttendanceLog::query()->where('action', 'auto_alpa')->count());
    }

    public function test_generate_alpa_only_marks_teachers_who_have_schedule_on_that_day(): void
    {
        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->get();
        $scheduledTeacher = $teachers->first();
        $unscheduledTeacher = $teachers->last();

        $this->mock(TeachingScheduleService::class)
            ->shouldReceive('scheduledTeacherIds')
            ->andReturn([(int) $scheduledTeacher->id]);

        /** @var GenerateAlpaService $service */
        $service = app(GenerateAlpaService::class);
        $result = $service->generateForDate('2026-08-12', $this->admin->id);

        // 1 guru berjadwal + 8 siswa aktif = 9
        $this->assertFalse($result['skipped']);
        $this->assertSame(9, $result['createdCount']);
        $this->assertDatabaseHas('attendances', [
            'date' => '2026-08-12',
            'attendable_type' => 'teacher',
            'attendable_id' => $scheduledTeacher->id,
            'status' => 'alpa',
        ]);
        $this->assertDatabaseMissing('attendances', [
            'date' => '2026-08-12',
            'attendable_type' => 'teacher',
            'attendable_id' => $unscheduledTeacher->id,
        ]);
        $this->assertSame(9, \App\Models\AttendanceLog::query()->where('action', 'auto_alpa')->count());
    }

    public function test_generate_alpa_skips_when_schedule_database_unavailable(): void
    {
        $this->mock(TeachingScheduleService::class)
            ->shouldReceive('scheduledTeacherIds')
            ->andThrow(new \RuntimeException('Database jadwal mengajar tidak dapat diakses.'));

        /** @var GenerateAlpaService $service */
        $service = app(GenerateAlpaService::class);
        $result = $service->generateForDate('2026-08-12', $this->admin->id);

        $this->assertTrue($result['skipped']);
        $this->assertSame(0, $result['createdCount']);
        $this->assertSame(0, Attendance::query()->whereDate('date', '2026-08-12')->count());
    }

    public function test_daily_teacher_report_and_export_show_tidak_ada_jadwal_without_teaching_schedule(): void
    {
        $this->actingAs($this->admin);

        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->get();
        $scheduledTeacher = $teachers[0];
        $unscheduledTeacherWithAttendance = $teachers[1];
        $unscheduledTeacherWithoutAttendance = $teachers[2];

        // Rabu, 12 Agustus 2026
        TeachingSchedule::create([
            'teacher_id' => $scheduledTeacher->id,
            'day_of_week' => 3,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
        ]);

        Attendance::create([
            'date' => '2026-08-12',
            'attendable_type' => 'teacher',
            'attendable_id' => $unscheduledTeacherWithAttendance->id,
            'status' => 'hadir',
            'check_in' => '06:50:00',
            'recorded_by' => $this->admin->id,
        ]);

        $this->get('/reports/daily?target=teacher&date=2026-08-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ReportsPage')
                ->where('filters.date', '2026-08-12')
                ->where('filters.target', 'teacher')
                ->where('scheduledTeacherIds', [(int) $scheduledTeacher->id])
            );

        $response = $this->get('/reports/export?type=daily&target=teacher&date=2026-08-12&format=xlsx');
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'daily-teacher').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $rows = [];
        $reader = new Reader;
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($path);

        $statuses = [];
        foreach ($rows as $row) {
            if (count($row) >= 7 && is_numeric($row[0] ?? null)) {
                $statuses[(string) $row[1]] = (string) $row[5];
            }
        }

        $this->assertSame('Belum Absen', $statuses[$scheduledTeacher->name] ?? null);
        $this->assertSame('Hadir', $statuses[$unscheduledTeacherWithAttendance->name] ?? null);
        $this->assertSame('Tidak Ada Jadwal', $statuses[$unscheduledTeacherWithoutAttendance->name] ?? null);

        $flat = implode("\n", array_map(fn ($row) => implode(' | ', array_map('strval', $row)), $rows));
        $this->assertStringContainsString('Tidak Ada Jadwal: 2', $flat);
        $this->assertStringContainsString('Belum Absen: 1', $flat);
    }

    public function test_daily_report_marks_holidays_and_non_operational_days_as_libur(): void
    {
        $this->actingAs($this->admin);

        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->get();
        $scheduledTeacher = $teachers[0];

        // Senin, 17 Agustus 2026: libur nasional; guru tetap punya jadwal mengajar.
        TeachingSchedule::create([
            'teacher_id' => $scheduledTeacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
        ]);

        $this->get('/reports/daily?target=teacher&date=2026-08-17')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ReportsPage')
                ->where('isOffDay', true)
                ->where('offDayName', 'Hari Kemerdekaan RI')
                ->where('scheduledTeacherIds', [])
            );

        $teacherXlsx = $this->get('/reports/export?type=daily&target=teacher&date=2026-08-17&format=xlsx');
        $teacherXlsx->assertOk();
        $teacherPath = tempnam(sys_get_temp_dir(), 'libur-guru').'.xlsx';
        file_put_contents($teacherPath, $teacherXlsx->streamedContent());
        $teacherRows = [];
        $reader = new Reader;
        $reader->open($teacherPath);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $teacherRows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($teacherPath);

        $teacherStatuses = [];
        foreach ($teacherRows as $row) {
            if (count($row) >= 7 && is_numeric($row[0] ?? null)) {
                $teacherStatuses[] = (string) $row[5];
            }
        }
        $this->assertCount(4, $teacherStatuses);
        $this->assertSame(array_fill(0, 4, 'Libur'), $teacherStatuses);
        $teacherFlat = implode("\n", array_map(fn ($row) => implode(' | ', array_map('strval', $row)), $teacherRows));
        $this->assertStringContainsString('Libur: 4', $teacherFlat);
        $this->assertStringContainsString('Belum Absen: 0', $teacherFlat);
        $this->assertStringContainsString('Tidak Ada Jadwal: 0', $teacherFlat);

        // Rentang libur madrasah: Senin–Rabu, 14–16 September 2026.
        Holiday::create([
            'date' => '2026-09-14',
            'end_date' => '2026-09-16',
            'name' => 'Libur Semester Ganjil',
            'description' => 'Libur madrasah di tengah semester',
            'is_national' => false,
        ]);

        $this->get('/reports/daily?target=student&date=2026-09-15')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ReportsPage')
                ->where('isOffDay', true)
                ->where('offDayName', 'Libur Semester Ganjil')
            );

        $studentXlsx = $this->get('/reports/export?type=daily&target=student&date=2026-09-15&format=xlsx');
        $studentXlsx->assertOk();
        $studentPath = tempnam(sys_get_temp_dir(), 'libur-siswa').'.xlsx';
        file_put_contents($studentPath, $studentXlsx->streamedContent());
        $studentRows = [];
        $reader = new Reader;
        $reader->open($studentPath);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $studentRows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($studentPath);

        $studentStatuses = [];
        foreach ($studentRows as $row) {
            if (count($row) >= 9 && is_numeric($row[0] ?? null)) {
                $studentStatuses[] = (string) $row[7];
            }
        }
        $this->assertCount(8, $studentStatuses);
        $this->assertSame(array_fill(0, 8, 'Libur'), $studentStatuses);
        $studentFlat = implode("\n", array_map(fn ($row) => implode(' | ', array_map('strval', $row)), $studentRows));
        $this->assertStringContainsString('Libur: 8', $studentFlat);

        // Minggu, 23 Agustus 2026: hari non-operasional (bukan hari madrasah).
        $this->get('/reports/daily?target=teacher&date=2026-08-23')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ReportsPage')
                ->where('isOffDay', true)
                ->where('offDayName', null)
            );
    }

    public function test_guru_portal_marks_today_as_libur_on_holiday(): void
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        Holiday::query()->delete();
        Holiday::create([
            'date' => $today,
            'end_date' => $today,
            'name' => 'Libur Uji Portal Guru',
            'description' => 'Uji status libur portal guru',
            'is_national' => false,
        ]);

        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $this->actingAs($guru)
            ->get('/guru')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('GuruPage')
                ->where('isTodayOff', true)
                ->where('todayHolidayName', 'Libur Uji Portal Guru')
            );
    }

    public function test_admin_can_update_notes_and_absence_statuses_require_notes(): void
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        $attendance = Attendance::query()->firstOrFail();
        CarbonImmutable::setTestNow(CarbonImmutable::parse($attendance->date->format('Y-m-d').' 08:00:00', $timezone));

        try {
            $this->actingAs($this->admin);

            $attendance->update(['status' => 'izin', 'notes' => null]);

            $this->put("/attendances/{$attendance->id}", [
                'status' => 'izin',
                'check_in' => '',
                'check_out' => '',
                'notes' => '',
                'reason' => 'Uji validasi catatan',
            ])->assertSessionHasErrors('notes');

            $this->patch("/attendances/{$attendance->id}/notes", ['notes' => ''])
                ->assertSessionHasErrors('notes');

            $this->patch("/attendances/{$attendance->id}/notes", ['notes' => 'Surat izin dari dokter'])
                ->assertRedirect()
                ->assertSessionHas('success');

            $this->assertDatabaseHas('attendances', [
                'id' => $attendance->id,
                'notes' => 'Surat izin dari dokter',
            ]);
            $this->assertDatabaseHas('attendance_logs', [
                'attendance_id' => $attendance->id,
                'action' => 'admin_correction',
                'reason' => 'Edit catatan kehadiran',
            ]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_admin_correction_creates_audit_log_and_exports_work(): void
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        $attendance = Attendance::query()->firstOrFail();
        CarbonImmutable::setTestNow(CarbonImmutable::parse($attendance->date->format('Y-m-d').' 08:00:00', $timezone));

        try {
            $this->actingAs($this->admin);

            $this->put("/attendances/{$attendance->id}", [
                'status' => 'izin',
                'check_in' => '',
                'check_out' => '',
                'notes' => 'Koreksi demo',
                'reason' => 'Surat izin resmi menyusul',
            ])->assertRedirect();
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'status' => 'izin',
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'attendance_id' => $attendance->id,
            'action' => 'admin_correction',
            'reason' => 'Surat izin resmi menyusul',
        ]);

        // Rekap bulanan tersedia; halaman laporan semester tetap dihapus
        $this->get('/reports/monthly')->assertOk();
        $this->get('/reports/monthly?target=teacher&month=2026-08')->assertOk();
        $this->get('/reports/semester')->assertNotFound();

        $monthlyTeacher = Teacher::query()->firstOrFail();
        $monthlyTeacherPdf = $this->get("/reports/monthly/export?target=teacher&entity_id={$monthlyTeacher->id}&month=2026-08&format=pdf");
        $monthlyTeacherPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $monthlyTeacherPdf->headers->get('Content-Type'));
        // Format PDF rekap guru mengikuti portal Guru: portrait, semua guru aktif, satu halaman per guru.
        $teacherPdfContent = (string) $monthlyTeacherPdf->getContent();
        $this->assertMatchesRegularExpression(
            '/MediaBox\s*\[\s*0\.0+\s+0\.0+\s+595\.\d+\s+841\.\d+\s*\]/',
            $teacherPdfContent,
        );
        $activeTeacherCount = Teacher::query()->where('is_active', true)->count();
        $this->assertGreaterThan(1, $activeTeacherCount);
        $this->assertSame($activeTeacherCount, preg_match_all('/\/Type\s*\/Page\b(?!s)/', $teacherPdfContent));

        // Tanpa entity_id tetap menghasilkan PDF semua guru (satu lembar per guru).
        $allTeachersPdf = $this->get('/reports/monthly/export?target=teacher&month=2026-08&format=pdf');
        $allTeachersPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $allTeachersPdf->headers->get('Content-Type'));

        $monthlyStudent = Student::query()->firstOrFail();
        $monthlyStudentXlsx = $this->get("/reports/monthly/export?target=student&entity_id={$monthlyStudent->id}&month=2026-08&format=xlsx");
        $monthlyStudentXlsx->assertOk();
        $contentType = (string) $monthlyStudentXlsx->headers->get('Content-Type');
        $this->assertTrue(
            str_contains($contentType, 'spreadsheetml') || str_contains($contentType, 'text/csv'),
            "Unexpected export Content-Type: {$contentType}"
        );
        $this->assertNotEmpty($monthlyStudentXlsx->streamedContent());

        // Verify spreadsheet (XLSX or CSV fallback when ext-zip is off) & PDF exports stream cleanly
        $xlsx = $this->get('/reports/export?type=daily&target=student&format=xlsx');
        $xlsx->assertOk();
        $contentType = (string) $xlsx->headers->get('Content-Type');
        $this->assertTrue(
            str_contains($contentType, 'spreadsheetml') || str_contains($contentType, 'text/csv'),
            "Unexpected export Content-Type: {$contentType}"
        );
        $this->assertNotEmpty($xlsx->streamedContent());

        $pdf = $this->get('/reports/export?type=daily&target=teacher&format=pdf');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));

        $dailyPdf = $this->get('/reports/export?type=daily&target=student&format=pdf');
        $dailyPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $dailyPdf->headers->get('Content-Type'));

        $class7A = SchoolClass::query()->where('name', 'VII-A')->firstOrFail();
        $studentClassPdf = $this->get("/reports/export?type=daily&target=student&class_id={$class7A->id}&format=pdf");
        $studentClassPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $studentClassPdf->headers->get('Content-Type'));

        $cardsPdf = $this->get('/cards/export-pdf?target=student');
        $cardsPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $cardsPdf->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', strtolower((string) $cardsPdf->headers->get('Content-Disposition')));
        $this->assertSame('DENY', $cardsPdf->headers->get('X-Frame-Options'));
        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $cardsPdf->headers->get('Content-Security-Policy'),
        );
    }

    public function test_admin_can_create_and_update_teachers_and_students_without_optional_fields(): void
    {
        $this->actingAs($this->admin);
        $class7A = SchoolClass::query()->where('name', 'VII-A')->firstOrFail();

        $this->post('/teachers', [
            'nip' => '199901012026011001',
            'name' => 'Guru Uji Baru',
            'position' => 'Guru IPA',
            'phone' => '',
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertRedirect()->assertSessionHas('success');

        $teacher = Teacher::query()->where('name', 'Guru Uji Baru')->firstOrFail();
        $linkedUser = User::query()->where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertSame('199901012026011001', $linkedUser->username);
        $this->assertSame($teacher->name, $linkedUser->name);
        $this->assertSame('guru', $linkedUser->role);

        $this->put("/teachers/{$teacher->id}", [
            'nip' => '199901012026011001',
            'name' => 'Guru Uji Diubah',
            'position' => 'Guru Matematika',
            'phone' => '08123456789',
            'role' => 'wali_kelas',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('teachers', [
            'id' => $teacher->id,
            'name' => 'Guru Uji Diubah',
            'position' => 'Guru Matematika',
        ]);
        $linkedUser->refresh();
        $this->assertSame('Guru Uji Diubah', $linkedUser->name);
        $this->assertSame('wali_kelas', $linkedUser->role);

        $this->post('/students', [
            'nisn' => '0199998888',
            'name' => 'Siswa Uji Baru',
            'gender' => 'L',
            'class_id' => $class7A->id,
            'parent_phone' => '',
        ])->assertRedirect()->assertSessionHas('success');

        $student = Student::query()->where('name', 'Siswa Uji Baru')->firstOrFail();

        $this->put("/students/{$student->id}", [
            'nisn' => '0199998888',
            'name' => 'Siswa Uji Diubah',
            'gender' => 'P',
            'class_id' => $class7A->id,
            'parent_phone' => '08129876543',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'name' => 'Siswa Uji Diubah',
            'gender' => 'P',
        ]);
    }

    public function test_guru_portal_is_scoped_to_own_attendance_and_blocks_other_roles(): void
    {
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $otherTeacher = Teacher::query()->where('id', '!=', $guru->teacher_id)->firstOrFail();

        $this->actingAs($guru);
        $this->get('/guru')->assertOk();
        $this->get('/guru/schedule')->assertOk();
        $this->get('/guru/monthly')->assertNotFound();
        $this->get('/guru/semester')->assertNotFound();

        $portalHtml = $this->get('/guru')->getContent();
        $this->assertStringNotContainsString('TCH-', (string) $portalHtml);
        $this->assertStringNotContainsString('STD-', (string) $portalHtml);
        $this->assertStringNotContainsString($otherTeacher->name, (string) $portalHtml);

        $this->get('/dashboard')->assertForbidden();
        $this->get('/kiosk')->assertForbidden();
        $this->get('/reports/daily')->assertForbidden();
        $this->get('/students')->assertForbidden();
        $this->get('/teachers')->assertForbidden();
        $this->get('/cards')->assertForbidden();
        $this->get('/settings/school')->assertForbidden();

        $xlsx = $this->get('/guru/export?type=daily&format=xlsx');
        $xlsx->assertOk();
        $this->assertNotEmpty($xlsx->streamedContent());

        $pdf = $this->get('/guru/export?type=daily&format=pdf');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
    }

    public function test_admin_manages_guru_accounts_from_data_guru_instead_of_settings(): void
    {
        $this->actingAs($this->admin);
        $linkedTeacherIds = User::query()->whereNotNull('teacher_id')->pluck('teacher_id')->all();
        $teacher = Teacher::query()
            ->where('is_active', true)
            ->whereNotIn('id', $linkedTeacherIds)
            ->firstOrFail();
        $expectedUsername = trim((string) ($teacher->nip ?: $teacher->nuptk));

        // Tab akun di Pengaturan hanya untuk Admin/Piket/Kepala Madrasah; akun guru ditolak.
        $this->post('/users', [
            'name' => 'Akun Guru Tanpa Link',
            'username' => '50205216100099',
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertSessionHasErrors('role');
        $this->post('/users', [
            'name' => 'Akun Wali Kelas',
            'username' => '50205216100098',
            'role' => 'wali_kelas',
            'password' => 'secret123',
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['username' => '50205216100099']);

        // Guru lama tanpa akun dapat dibuatkan akun dari Data Guru.
        $this->post("/teachers/{$teacher->id}/account", [
            'role' => 'guru',
            'password' => 'secret123',
            'kiosk_pin' => '567890',
        ])->assertRedirect()->assertSessionHas('success');

        $account = User::query()->where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertSame($expectedUsername, $account->username);
        $this->assertSame($teacher->name, $account->name);
        $this->assertSame('guru', $account->role);
        $this->assertTrue(Hash::check('secret123', $account->password));
        $this->assertTrue(Hash::check('567890', (string) $account->kiosk_pin_hash));

        // Guru yang sama tidak dapat dibuatkan akun kedua.
        $this->post("/teachers/{$teacher->id}/account", [
            'role' => 'wali_kelas',
            'password' => 'secret123',
        ])->assertSessionHasErrors('username');

        // Daftar akun di Pengaturan hanya memuat Admin/Piket/Kepala Madrasah.
        $this->get('/settings/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('SettingsPage')
                ->where('users', fn ($users): bool => collect($users)->every(
                    fn ($user): bool => in_array($user['role'], ['admin', 'piket', 'kepala_madrasah'], true)
                ))
            );

        // Edit dari Data Guru menyinkronkan nama, username, peran, sandi, dan PIN.
        $newTeacher = Teacher::query()
            ->where('is_active', true)
            ->whereNotIn('id', array_merge($linkedTeacherIds, [$teacher->id]))
            ->firstOrFail();
        $this->post('/teachers', [
            'nip' => '199901012026011066',
            'name' => 'Guru Akun Baru',
            'position' => 'Guru IPA',
            'phone' => '',
            'role' => 'guru',
            'password' => 'rahasia123',
            'kiosk_pin' => '123456',
        ])->assertRedirect()->assertSessionHas('success');

        $created = Teacher::query()->where('nip', '199901012026011066')->firstOrFail();
        $createdAccount = User::query()->where('teacher_id', $created->id)->firstOrFail();
        $this->assertSame('199901012026011066', $createdAccount->username);
        $this->assertTrue(Hash::check('123456', (string) $createdAccount->kiosk_pin_hash));

        $this->put("/teachers/{$created->id}", [
            'nip' => '199901012026011067',
            'name' => 'Guru Akun Diperbarui',
            'position' => 'Guru Matematika',
            'phone' => '',
            'role' => 'wali_kelas',
            'password' => 'rahasia456',
            'kiosk_pin' => '654321',
        ])->assertRedirect()->assertSessionHas('success');

        $createdAccount->refresh();
        $this->assertSame('199901012026011067', $createdAccount->username);
        $this->assertSame('Guru Akun Diperbarui', $createdAccount->name);
        $this->assertSame('wali_kelas', $createdAccount->role);
        $this->assertTrue(Hash::check('rahasia456', $createdAccount->password));
        $this->assertTrue(Hash::check('654321', (string) $createdAccount->kiosk_pin_hash));

        // Hapus guru juga menghapus akun tertautnya.
        $this->delete("/teachers/{$created->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $createdAccount->id]);

        // Guru dengan PegID/NUPTK duplikat ditolak sebagai nama pengguna.
        $this->post('/teachers', [
            'nip' => $newTeacher->nip,
            'name' => 'Duplikat',
            'position' => 'Guru IPA',
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertSessionHasErrors('nip');
    }

    public function test_admin_can_delete_teacher_and_student_without_attendance_history(): void
    {
        $this->actingAs($this->admin);

        $class = SchoolClass::query()->firstOrFail();

        $teacher = Teacher::create([
            'nip' => '199900000000000099',
            'name' => 'Guru Akan Dihapus',
            'position' => 'Guru Mata Pelajaran',
        ]);
        $student = Student::create([
            'nisn' => '8800112233',
            'name' => 'Siswa Akan Dihapus',
            'gender' => 'L',
            'class_id' => $class->id,
        ]);

        $this->delete("/students/{$student->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('students', ['id' => $student->id]);

        $this->delete("/teachers/{$teacher->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('teachers', ['id' => $teacher->id]);

        // Guru dan siswa yang sudah memiliki riwayat presensi tidak boleh dihapus.
        $teacherWithHistory = Teacher::create([
            'nip' => '199900000000000098',
            'name' => 'Guru Bersejarah',
            'position' => 'Guru Mata Pelajaran',
        ]);
        $studentWithHistory = Student::create([
            'nisn' => '8800112244',
            'name' => 'Siswa Bersejarah',
            'gender' => 'P',
            'class_id' => $class->id,
        ]);

        Attendance::create([
            'date' => '2026-08-12',
            'attendable_type' => 'teacher',
            'attendable_id' => $teacherWithHistory->id,
            'status' => 'hadir',
        ]);
        Attendance::create([
            'date' => '2026-08-12',
            'attendable_type' => 'student',
            'attendable_id' => $studentWithHistory->id,
            'status' => 'hadir',
        ]);

        $this->delete("/teachers/{$teacherWithHistory->id}")->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('teachers', ['id' => $teacherWithHistory->id]);

        $this->delete("/students/{$studentWithHistory->id}")->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('students', ['id' => $studentWithHistory->id]);
    }

    public function test_excel_template_download_and_xlsx_import(): void
    {
        $this->actingAs($this->admin);

        // Template .xlsx: sheet pertama hanya header, contoh berada di sheet terpisah.
        $response = $this->get('/import-template/students');
        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type')
        );

        $templatePath = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($templatePath, $response->streamedContent());

        $reader = new Reader;
        $reader->open($templatePath);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            $sheets[] = $rows;
        }
        $reader->close();
        @unlink($templatePath);

        $this->assertCount(2, $sheets);
        $this->assertCount(1, $sheets[0]);
        $this->assertSame('NISN', $sheets[0][0][0]);
        $this->assertGreaterThan(1, count($sheets[1]));

        // Unggah file .xlsx dengan header + satu baris data.
        $xlsxPath = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($xlsxPath);
        $writer->addRow(Row::fromValues(['NISN', 'Nama Lengkap', 'Gender (L/P)', 'Nama Kelas', 'No HP Orang Tua']));
        $writer->addRow(Row::fromValues(['7766554401', 'Siswa Dari Excel', 'L', 'VII-A', '0812000111']));
        $writer->addRow(Row::fromValues(['7766554402', 'Siswa Kelas Salah', 'P', 'KELAS-GAIB', '0812000112']));
        $writer->close();

        $file = new UploadedFile(
            $xlsxPath,
            'siswa.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->post('/import-excel/students', ['file' => $file])
            ->assertRedirect()
            ->assertSessionHas('warning');
        @unlink($xlsxPath);

        $this->assertDatabaseHas('students', ['nisn' => '7766554401', 'name' => 'Siswa Dari Excel']);
        $this->assertDatabaseMissing('students', ['nisn' => '7766554402']);

        // Format selain xlsx/csv ditolak dengan pesan validasi.
        $invalid = UploadedFile::fake()->createWithContent('siswa.pdf', '%PDF-1.4');
        $this->post('/import-excel/students', ['file' => $invalid])
            ->assertSessionHasErrors('file');
    }

    public function test_admin_can_manage_teacher_additional_tasks(): void
    {
        $this->actingAs($this->admin);

        $this->post('/teachers', [
            'nip' => '199901012026011099',
            'name' => 'Guru Tugas Tambahan',
            'position' => 'Guru Matematika',
            'additional_tasks' => ['Waka Kurikulum', '  Guru   Piket ', 'waka kurikulum', 'Tim Kurikulum'],
            'phone' => '',
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertRedirect()->assertSessionHas('success');

        $teacher = Teacher::query()->where('nip', '199901012026011099')->firstOrFail();
        $this->assertSame(['Waka Kurikulum', 'Guru Piket', 'Tim Kurikulum'], $teacher->additional_tasks);
        $this->assertSame(['Waka Kurikulum', 'Guru Piket', 'Tim Kurikulum'], $teacher->additionalTaskLabels());

        $this->get('/teachers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('MasterDataPage')
                ->where('teachers', function ($teachers) use ($teacher): bool {
                    $row = collect($teachers)->firstWhere('id', $teacher->id);

                    return is_array($row)
                        && $row['additionalTasks'] === ['Waka Kurikulum', 'Guru Piket', 'Tim Kurikulum'];
                })
            );

        // Edit: ganti daftar tugas tambahan.
        $this->put("/teachers/{$teacher->id}", [
            'nip' => '199901012026011099',
            'name' => 'Guru Tugas Tambahan',
            'position' => 'Guru Matematika',
            'additional_tasks' => ['Pembina OSIS', 'Guru Piket'],
            'phone' => '08123456789',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(['Pembina OSIS', 'Guru Piket'], $teacher->fresh()->additional_tasks);

        // Permintaan tanpa field additional_tasks tidak menghapus tugas yang tersimpan.
        $this->put("/teachers/{$teacher->id}", [
            'nip' => '199901012026011099',
            'name' => 'Guru Tugas Tambahan',
            'position' => 'Guru Matematika',
            'phone' => '',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(['Pembina OSIS', 'Guru Piket'], $teacher->fresh()->additional_tasks);

        // Daftar kosong dari form menghapus tugas tambahan.
        $this->put("/teachers/{$teacher->id}", [
            'nip' => '199901012026011099',
            'name' => 'Guru Tugas Tambahan',
            'position' => 'Guru Matematika',
            'additional_tasks' => [],
            'phone' => '',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertNull($teacher->fresh()->additional_tasks);

        // Validasi: item non-teks dan jumlah berlebih ditolak.
        $this->post('/teachers', [
            'nip' => '199901012026011098',
            'name' => 'Guru Validasi',
            'position' => 'Guru Matematika',
            'additional_tasks' => [['bukan', 'teks']],
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertSessionHasErrors('additional_tasks.0');

        $this->post('/teachers', [
            'nip' => '199901012026011098',
            'name' => 'Guru Validasi',
            'position' => 'Guru Matematika',
            'additional_tasks' => array_map(
                fn (int $i): string => "Tugas {$i}",
                range(1, Teacher::MAX_ADDITIONAL_TASKS + 1),
            ),
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertSessionHasErrors('additional_tasks');
    }

    public function test_teacher_import_template_and_xlsx_support_additional_tasks(): void
    {
        $this->actingAs($this->admin);

        $response = $this->get('/import-template/teachers');
        $response->assertOk();

        $templatePath = tempnam(sys_get_temp_dir(), 'tpl-guru').'.xlsx';
        file_put_contents($templatePath, $response->streamedContent());

        $reader = new Reader;
        $reader->open($templatePath);
        $header = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $header = $row->toArray();
                break;
            }
            break;
        }
        $reader->close();
        @unlink($templatePath);

        $this->assertSame('Tugas Tambahan', $header[4]);

        $xlsxPath = tempnam(sys_get_temp_dir(), 'imp-guru').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($xlsxPath);
        $writer->addRow(Row::fromValues(['PegID', 'Nama Lengkap', 'Jabatan', 'No HP', 'Tugas Tambahan']));
        $writer->addRow(Row::fromValues([
            '199901012026011077',
            'Guru Dari Excel',
            'Guru Fikih',
            '0812000222',
            'Waka Kesiswaan, Guru Piket',
        ]));
        $writer->close();

        $file = new UploadedFile(
            $xlsxPath,
            'guru.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->post('/import-excel/teachers', ['file' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');
        @unlink($xlsxPath);

        $teacher = Teacher::query()->where('nip', '199901012026011077')->firstOrFail();
        $this->assertSame(['Waka Kesiswaan', 'Guru Piket'], $teacher->additional_tasks);
    }

    public function test_daily_report_locks_actions_after_checkout_time_and_on_previous_days(): void
    {
        $this->actingAs($this->admin);
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';

        try {
            // Rabu 2026-08-12 pukul 10:00 (sebelum jam pulang guru 13:30 & siswa 14:00)
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-12 10:00:00', $timezone));

            $this->get('/reports/daily?target=teacher&date=2026-08-12')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('ReportsPage')
                    ->where('actionsLocked', false)
                );

            $this->get('/reports/daily?target=student&date=2026-08-12')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('ReportsPage')
                    ->where('actionsLocked', false)
                );

            // Hari sebelumnya tetap terkunci meski masih pagi
            $this->get('/reports/daily?target=teacher&date=2026-08-11')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('actionsLocked', true)
                );

            $this->get('/reports/daily?target=student&date=2026-08-11')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('actionsLocked', true)
                );

            // Pukul 13:45 (sudah masuk jam pulang siswa 13:30, belum jam pulang guru 14:00)
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-12 13:45:00', $timezone));

            $this->get('/reports/daily?target=student&date=2026-08-12')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('actionsLocked', true)
                );

            $this->get('/reports/daily?target=teacher&date=2026-08-12')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('actionsLocked', false)
                );

            // Pukul 14:00 (sudah masuk jam pulang guru 14:00)
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-12 14:00:00', $timezone));

            $this->get('/reports/daily?target=teacher&date=2026-08-12')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('actionsLocked', true)
                );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_piket_location_geofencing_blocks_out_of_range_and_allows_in_range(): void
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-12 07:10:00', $timezone));

        try {
            // Super Admin mencoba mengaktifkan lokasi tanpa koordinat -> gagal validasi
            $this->actingAs($this->admin)
                ->put('/settings/school', [
                    'section' => 'location',
                    'piket_location_enabled' => true,
                    'location_latitude' => '',
                    'location_longitude' => '',
                    'location_radius_meters' => 150,
                ])
                ->assertSessionHasErrors('location_latitude');

            // Super Admin mengatur titik koordinat madrasah dan mengaktifkan wajib lokasi Petugas Piket
            $this->actingAs($this->admin)
                ->put('/settings/school', [
                    'section' => 'location',
                    'piket_location_enabled' => true,
                    'location_latitude' => -8.6500000,
                    'location_longitude' => 116.5300000,
                    'location_radius_meters' => 150,
                ])
                ->assertRedirect();

            $setting = SchoolSetting::current()->fresh();
            $this->assertTrue((bool) $setting?->piket_location_enabled);
            $this->assertSame(150, (int) $setting?->location_radius_meters);

            $student = Student::query()->where('is_active', true)->firstOrFail();
            $otherStudent = Student::query()->where('is_active', true)->where('id', '!=', $student->id)->firstOrFail();
            $existingAttendance = Attendance::query()->firstOrFail();

            // 1. Petugas Piket tanpa koordinat GPS ditolak pada Scan QR dan Input Manual
            $this->actingAs($this->piket)
                ->postJson('/api/attendance/scan', [
                    'qr_token' => $student->qr_token,
                ])
                ->assertStatus(422)
                ->assertJsonPath('code', 'LOCATION_REQUIRED');

            $this->actingAs($this->piket)
                ->post('/attendances/manual', [
                    'date' => '2026-08-12',
                    'attendable_type' => 'student',
                    'attendable_id' => $otherStudent->id,
                    'status' => 'sakit',
                    'notes' => 'Demam',
                ])
                ->assertRedirect()
                ->assertSessionHas('error');

            $this->assertDatabaseMissing('attendances', [
                'date' => '2026-08-12',
                'attendable_type' => 'student',
                'attendable_id' => $otherStudent->id,
            ]);

            // 2. Petugas Piket di luar radius (~556 meter dari titik madrasah) ditolak pada scan & koreksi
            $this->actingAs($this->piket)
                ->postJson('/api/attendance/scan', [
                    'qr_token' => $student->qr_token,
                    'latitude' => -8.6550000,
                    'longitude' => 116.5300000,
                ])
                ->assertStatus(422)
                ->assertJsonPath('code', 'LOCATION_OUT_OF_RANGE');

            $originalNotes = $existingAttendance->notes;
            $this->actingAs($this->piket)
                ->patch("/attendances/{$existingAttendance->id}/notes", [
                    'notes' => 'Coba ubah dari luar madrasah',
                    'latitude' => -8.6550000,
                    'longitude' => 116.5300000,
                ])
                ->assertRedirect()
                ->assertSessionHas('error');

            $this->assertSame($originalNotes, $existingAttendance->fresh()?->notes);

            // 3. Petugas Piket di dalam radius (~40 meter dari titik madrasah) diizinkan
            $this->actingAs($this->piket)
                ->postJson('/api/attendance/scan', [
                    'qr_token' => $student->qr_token,
                    'latitude' => -8.6503000,
                    'longitude' => 116.5302000,
                ])
                ->assertOk()
                ->assertJsonPath('ok', true);

            $this->actingAs($this->piket)
                ->post('/attendances/manual', [
                    'date' => '2026-08-12',
                    'attendable_type' => 'student',
                    'attendable_id' => $otherStudent->id,
                    'status' => 'izin',
                    'notes' => 'Izin keluarga',
                    'latitude' => -8.6503000,
                    'longitude' => 116.5302000,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors()
                ->assertSessionMissing('error');

            $this->assertDatabaseHas('attendances', [
                'date' => '2026-08-12',
                'attendable_type' => 'student',
                'attendable_id' => $otherStudent->id,
                'status' => 'izin',
            ]);

            // 4. Super Admin tidak terblokir oleh pembatasan lokasi Petugas Piket
            $thirdStudent = Student::query()
                ->where('is_active', true)
                ->whereNotIn('id', [$student->id, $otherStudent->id])
                ->firstOrFail();

            $this->actingAs($this->admin)
                ->postJson('/api/attendance/scan', [
                    'qr_token' => $thirdStudent->qr_token,
                ])
                ->assertOk()
                ->assertJsonPath('ok', true);

            // 5. Koordinat mentah madrasah tidak dikirim ke props Petugas Piket, hanya ke Admin
            $this->actingAs($this->piket)
                ->get('/kiosk')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('schoolSetting.piketLocationEnabled', true)
                    ->where('schoolSetting.locationConfigured', true)
                    ->where('schoolSetting.locationLatitude', null)
                    ->where('schoolSetting.locationLongitude', null)
                    ->where('teachers.0.phone', '')
                    ->where('students.0.parentPhone', '')
                );

            $this->actingAs($this->admin)
                ->get('/settings/operational')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('schoolSetting.locationLatitude', -8.65)
                    ->where('schoolSetting.locationLongitude', 116.53)
                );

            // 6. Endpoint verifikasi lokasi server bekerja tanpa membocorkan koordinat madrasah
            $this->actingAs($this->piket)
                ->postJson('/api/location/verify', [
                    'latitude' => -8.6503000,
                    'longitude' => 116.5302000,
                ])
                ->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('status', 'ready')
                ->assertJsonMissing(['latitude' => -8.65]);

            $this->actingAs($this->piket)
                ->postJson('/api/location/verify', [
                    'latitude' => -8.6550000,
                    'longitude' => 116.5300000,
                ])
                ->assertOk()
                ->assertJsonPath('ok', false)
                ->assertJsonPath('status', 'out_of_range');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_server_enforces_action_window_lock_and_spreadsheet_sanitization(): void
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        $student = Student::query()->where('is_active', true)->firstOrFail();

        // Uji sanitasi formula spreadsheet (CWE-1236)
        $this->assertSame("'=CMD|' /C calc'!A0", ReportFormatter::sanitizeSpreadsheetCell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+1+1", ReportFormatter::sanitizeSpreadsheetCell('+1+1'));
        $this->assertSame("'-2+3", ReportFormatter::sanitizeSpreadsheetCell('-2+3'));
        $this->assertSame("'@SUM(1,2)", ReportFormatter::sanitizeSpreadsheetCell('@SUM(1,2)'));
        $this->assertSame('-', ReportFormatter::sanitizeSpreadsheetCell('-'));
        $this->assertSame('Sakit demam', ReportFormatter::sanitizeSpreadsheetCell('Sakit demam'));

        try {
            // Hari Rabu 2026-08-12 pukul 14:00 (setelah jam mulai pulang siswa 13:30)
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-12 14:00:00', $timezone));

            // Petugas Piket ditolak untuk tanggal hari sebelumnya, tanggal mendatang, dan setelah jam pulang
            $this->actingAs($this->piket)
                ->post('/attendances/manual', [
                    'date' => '2026-08-11',
                    'attendable_type' => 'student',
                    'attendable_id' => $student->id,
                    'status' => 'sakit',
                    'notes' => 'Coba input hari lalu',
                ])
                ->assertForbidden();

            $this->actingAs($this->piket)
                ->post('/attendances/manual', [
                    'date' => '2026-08-13',
                    'attendable_type' => 'student',
                    'attendable_id' => $student->id,
                    'status' => 'sakit',
                    'notes' => 'Coba input besok',
                ])
                ->assertForbidden();

            $this->actingAs($this->piket)
                ->post('/attendances/manual', [
                    'date' => '2026-08-12',
                    'attendable_type' => 'student',
                    'attendable_id' => $student->id,
                    'status' => 'sakit',
                    'notes' => 'Coba input setelah jam pulang',
                ])
                ->assertForbidden();

            // Super Admin juga ikut dikunci pada hari sebelumnya, tanggal mendatang, dan setelah jam mulai pulang
            $existing = Attendance::query()->firstOrFail();
            $this->actingAs($this->admin)
                ->post('/attendances/manual', [
                    'date' => '2026-08-11',
                    'attendable_type' => 'student',
                    'attendable_id' => $student->id,
                    'status' => 'sakit',
                    'notes' => 'Coba admin input hari lalu',
                ])
                ->assertForbidden();

            $this->actingAs($this->admin)
                ->post('/attendances/manual', [
                    'date' => '2026-08-12',
                    'attendable_type' => 'student',
                    'attendable_id' => $student->id,
                    'status' => 'sakit',
                    'notes' => 'Coba admin input setelah jam pulang',
                ])
                ->assertForbidden();

            // Uji koreksi Super Admin pada catatan hari sebelumnya juga ditolak (403)
            $existingDate = CarbonImmutable::parse($existing->date->format('Y-m-d'), $timezone);
            CarbonImmutable::setTestNow($existingDate->addDay()->setTime(8, 0));

            $this->actingAs($this->admin)
                ->put("/attendances/{$existing->id}", [
                    'status' => 'hadir',
                    'check_in' => '07:05',
                    'check_out' => '13:45',
                    'notes' => 'Koreksi hari lalu',
                    'reason' => 'Coba koreksi setelah terkunci',
                ])
                ->assertForbidden();

            // Saat masih dalam jam aktif pada tanggal catatan, Super Admin dapat mengoreksi dan format jam divalidasi ketat
            CarbonImmutable::setTestNow($existingDate->setTime(8, 0));

            $this->actingAs($this->admin)
                ->put("/attendances/{$existing->id}", [
                    'status' => 'hadir',
                    'check_in' => 'invalid',
                    'check_out' => '',
                    'notes' => '',
                    'reason' => 'Uji format jam',
                ])
                ->assertSessionHasErrors('check_in');

            $this->actingAs($this->admin)
                ->put("/attendances/{$existing->id}", [
                    'status' => 'hadir',
                    'check_in' => '07:05',
                    'check_out' => '13:45',
                    'notes' => 'Koreksi admin',
                    'reason' => 'Koreksi pada jam aktif',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
