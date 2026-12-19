<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\GenerateAlpaService;
use App\Services\TeachingScheduleService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_piket_access_and_today_only_operational_permissions(): void
    {
        $this->actingAs($this->piket);

        // Petugas piket mendapat akses menu Manajemen terbatas:
        // Laporan (Guru, Siswa, Rekap Bulanan) dan Jadwal Mengajar.
        // Halaman Audit Log, Data Siswa, Data Guru, Data Kelas, dan Kartu QR tidak boleh diakses.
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
        $this->get('/reports/logs')->assertForbidden();
        $this->get('/cards')->assertForbidden();
        $this->get('/cards/export-pdf?target=student')->assertForbidden();

        $this->get('/teaching-schedules')->assertOk();
        $this->get('/teaching-schedules/recap')->assertOk();
        $this->get('/reports/daily')->assertOk();
        $this->get('/reports/daily?target=teacher')->assertOk();
        $this->get('/reports/monthly')->assertOk();
        $this->get('/reports/monthly/export?target=teacher&format=pdf')->assertOk();

        // Pengaturan sistem tetap hanya untuk Super Admin.
        $this->get('/settings/school')->assertForbidden();
        $this->get('/settings/users')->assertForbidden();
        $this->get('/academic-years')->assertForbidden();
        $this->get('/attendance-rules')->assertForbidden();
        $this->get('/holidays')->assertForbidden();
        $this->get('/kiosk')->assertOk();

        $setting = SchoolSetting::current();
        $today = CarbonImmutable::now($setting->timezone ?: 'Asia/Jakarta')->toDateString();
        $yesterday = CarbonImmutable::now($setting->timezone ?: 'Asia/Jakarta')->subDay()->toDateString();
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();

        // Piket cannot submit past-date manual attendance or past-date generate-absent
        $this->post('/attendances/manual', [
            'date' => $yesterday,
            'attendable_type' => 'teacher',
            'attendable_id' => $teacher->id,
            'status' => 'dinas',
        ])->assertForbidden();

        $this->post('/attendances/generate-absent', [
            'date' => $yesterday,
        ])->assertForbidden();

        // Piket CAN submit today's manual attendance (e.g. dinas for teacher) and today's generate-absent
        Attendance::query()->whereDate('date', $today)->where('attendable_type', 'teacher')->where('attendable_id', $teacher->id)->delete();

        $this->post('/attendances/manual', [
            'date' => $today,
            'attendable_type' => 'teacher',
            'attendable_id' => $teacher->id,
            'status' => 'dinas',
            'notes' => 'Rapat dinas Kemenag',
        ])->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'date' => $today,
            'attendable_type' => 'teacher',
            'attendable_id' => $teacher->id,
            'status' => 'dinas',
        ]);

        $this->mock(TeachingScheduleService::class)
            ->shouldReceive('scheduledTeacherIds')
            ->andReturn([]);

        $this->post('/attendances/generate-absent', ['date' => $today])->assertRedirect();
    }

    public function test_wali_kelas_is_strictly_scoped_to_homeroom_class_including_cards(): void
    {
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

        // Create a new Piket user with custom Kiosk PIN
        $this->post('/users', [
            'name' => 'Piket Sore',
            'username' => '50202062186099',
            'role' => 'piket',
            'password' => 'secret123',
            'kiosk_pin' => '5678',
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

    public function test_admin_can_update_notes_and_absence_statuses_require_notes(): void
    {
        $this->actingAs($this->admin);

        $attendance = Attendance::query()->firstOrFail();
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

        $this->actingAs($this->piket)
            ->patch("/attendances/{$attendance->id}/notes", ['notes' => 'Tidak boleh'])
            ->assertForbidden();
    }

    public function test_admin_correction_creates_audit_log_and_exports_work(): void
    {
        $this->actingAs($this->admin);

        $attendance = Attendance::query()->firstOrFail();

        $this->put("/attendances/{$attendance->id}", [
            'status' => 'izin',
            'check_in' => '',
            'check_out' => '',
            'notes' => 'Koreksi demo',
            'reason' => 'Surat izin resmi menyusul',
        ])->assertRedirect();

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
        ])->assertRedirect()->assertSessionHas('success');

        $teacher = Teacher::query()->where('name', 'Guru Uji Baru')->firstOrFail();

        $this->put("/teachers/{$teacher->id}", [
            'nip' => '199901012026011001',
            'name' => 'Guru Uji Diubah',
            'position' => 'Guru Matematika',
            'phone' => '08123456789',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('teachers', [
            'id' => $teacher->id,
            'name' => 'Guru Uji Diubah',
            'position' => 'Guru Matematika',
        ]);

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

    public function test_admin_can_create_guru_account_linked_to_teacher(): void
    {
        $this->actingAs($this->admin);
        $linkedTeacherIds = User::query()->whereNotNull('teacher_id')->pluck('teacher_id')->all();
        $teacher = Teacher::query()
            ->where('is_active', true)
            ->whereNotIn('id', $linkedTeacherIds)
            ->firstOrFail();

        $this->post('/users', [
            'name' => 'Akun Guru Tanpa Link',
            'username' => '50205216100099',
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertSessionHasErrors('teacher_id');

        $this->post('/users', [
            'name' => 'Nama Manual Diabaikan',
            'username' => '50205216100098',
            'role' => 'guru',
            'teacher_id' => $teacher->id,
            'password' => 'secret123',
        ])->assertRedirect()->assertSessionHas('success');

        // Nama & username akun guru otomatis mengikuti data guru (nama + PegID/NUPTK).
        $expectedUsername = trim((string) ($teacher->nip ?: $teacher->nuptk));
        $this->assertDatabaseHas('users', [
            'username' => $expectedUsername,
            'name' => $teacher->name,
            'role' => 'guru',
            'teacher_id' => $teacher->id,
        ]);

        // Guru yang sama tidak dapat dihubungkan ke akun kedua.
        $this->post('/users', [
            'username' => '50205216100097',
            'role' => 'guru',
            'teacher_id' => $teacher->id,
            'password' => 'secret123',
        ])->assertSessionHasErrors('teacher_id');

        // Halaman Pengaturan mengirim daftar guru dari Data Master untuk form akun.
        $this->get('/settings/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('SettingsPage')
                ->where('teachers', fn ($teachers) => collect($teachers)->contains('id', $teacher->id))
            );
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
        ])->assertSessionHasErrors('additional_tasks.0');

        $this->post('/teachers', [
            'nip' => '199901012026011098',
            'name' => 'Guru Validasi',
            'position' => 'Guru Matematika',
            'additional_tasks' => array_map(
                fn (int $i): string => "Tugas {$i}",
                range(1, Teacher::MAX_ADDITIONAL_TASKS + 1),
            ),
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
}
