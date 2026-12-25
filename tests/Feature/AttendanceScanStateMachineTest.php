<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Holiday;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeachingSchedule;
use App\Models\User;
use App\Services\AttendanceScanService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceScanStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceScanService $service;

    private User $piket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->service = app(AttendanceScanService::class);
        $this->piket = User::query()->where('role', 'piket')->firstOrFail();
    }

    public function test_invalid_token_and_inactive_entity_return_expected_errors(): void
    {
        $now = CarbonImmutable::parse('2026-08-03 06:50:00', 'Asia/Jakarta'); // Monday

        $notFound = $this->service->processScan('UNKNOWN-TOKEN', $this->piket, $now);
        $this->assertFalse($notFound['ok']);
        $this->assertSame(404, $notFound['httpStatus']);
        $this->assertSame('INVALID_TOKEN', $notFound['code']);

        $inactiveTeacher = Teacher::query()->where('is_active', false)->firstOrFail();
        $inactiveRes = $this->service->processScan($inactiveTeacher->qr_token, $this->piket, $now);
        $this->assertFalse($inactiveRes['ok']);
        $this->assertSame(403, $inactiveRes['httpStatus']);
        $this->assertSame('INACTIVE_ENTITY', $inactiveRes['code']);
    }

    public function test_holiday_and_weekend_block_scans(): void
    {
        $student = Student::query()->where('is_active', true)->firstOrFail();

        $holidayRes = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse('2026-08-17 06:55:00', 'Asia/Jakarta')
        );
        $this->assertSame(422, $holidayRes['httpStatus']);
        $this->assertSame('HOLIDAY', $holidayRes['code']);

        $sundayRes = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse('2026-08-09 06:55:00', 'Asia/Jakarta') // Sunday
        );
        $this->assertSame(422, $sundayRes['httpStatus']);
        $this->assertSame('NON_OPERATIONAL_DAY', $sundayRes['code']);
    }

    public function test_holiday_date_range_blocks_scans_on_every_day_in_range(): void
    {
        $student = Student::query()->where('is_active', true)->firstOrFail();

        Holiday::create([
            'date' => '2026-09-14',
            'end_date' => '2026-09-16',
            'name' => 'Libur Awal Pekan',
            'is_national' => false,
        ]);

        foreach (['2026-09-14 07:00:00', '2026-09-15 07:00:00', '2026-09-16 07:00:00'] as $moment) {
            $result = $this->service->processScan(
                $student->qr_token,
                $this->piket,
                CarbonImmutable::parse($moment, 'Asia/Jakarta')
            );
            $this->assertFalse($result['ok']);
            $this->assertSame(422, $result['httpStatus']);
            $this->assertSame('HOLIDAY', $result['code']);
        }
    }

    public function test_full_check_in_cooldown_early_checkout_and_checkout_lifecycle(): void
    {
        $student = Student::query()->where('is_active', true)->firstOrFail();
        $monday = '2026-08-03';
        Attendance::query()->whereDate('date', $monday)->delete();

        // Check in on time (07:00 <= 07:00 + 15m)
        $resIn = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 07:00:00", 'Asia/Jakarta')
        );
        $this->assertTrue($resIn['ok']);
        $this->assertSame('hadir', $resIn['status']);

        // Scan again after 2 mins -> cooldown 429
        $resCooldown = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 07:02:00", 'Asia/Jakarta')
        );
        $this->assertFalse($resCooldown['ok']);
        $this->assertSame(429, $resCooldown['httpStatus']);
        $this->assertSame('COOLDOWN_ACTIVE', $resCooldown['code']);

        // Scan at 10:00 (after cooldown, before checkout 13:30) -> 422
        $resEarly = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 10:00:00", 'Asia/Jakarta')
        );
        $this->assertFalse($resEarly['ok']);
        $this->assertSame(422, $resEarly['httpStatus']);
        $this->assertSame('BEFORE_CHECKOUT_TIME', $resEarly['code']);

        // Scan at 13:35 -> valid checkout 200
        $resOut = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 13:35:00", 'Asia/Jakarta')
        );
        $this->assertTrue($resOut['ok']);
        $this->assertSame('CHECK_OUT_SUCCESS', $resOut['code']);

        // Scan again at 13:50 -> already checked out 409
        $resDupOut = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 13:50:00", 'Asia/Jakarta')
        );
        $this->assertFalse($resDupOut['ok']);
        $this->assertSame(409, $resDupOut['httpStatus']);
        $this->assertSame('ALREADY_CHECKED_OUT', $resDupOut['code']);
    }

    public function test_teacher_without_schedule_on_today_is_blocked_with_scan_notification(): void
    {
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $monday = '2026-08-03';

        // Jadwal di hari lain tidak dianggap sebagai jadwal hari ini
        TeachingSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 2, // Selasa
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
        ]);

        $blocked = $this->service->processScan(
            $teacher->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 07:00:00", 'Asia/Jakarta') // Senin
        );
        $this->assertFalse($blocked['ok']);
        $this->assertSame(422, $blocked['httpStatus']);
        $this->assertSame('NO_TEACHING_SCHEDULE', $blocked['code']);
        $this->assertSame('warn', $blocked['tone']);
        $this->assertSame('Tidak Ada Jadwal Mengajar', $blocked['headline']);
        $this->assertStringContainsString('tidak memiliki jadwal mengajar', $blocked['message']);
        $this->assertSame($teacher->name, $blocked['entityName']);
        $this->assertSame($teacher->position, $blocked['entityRoleLabel']);
        $this->assertSame('teacher', $blocked['entityType']);
        $this->assertDatabaseMissing('attendances', [
            'date' => $monday,
            'attendable_type' => 'teacher',
            'attendable_id' => $teacher->id,
        ]);

        // Setelah guru memiliki jadwal di hari Senin, presensi dapat dilakukan
        TeachingSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 1, // Senin
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
        ]);

        $allowed = $this->service->processScan(
            $teacher->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 07:00:00", 'Asia/Jakarta')
        );
        $this->assertTrue($allowed['ok']);
        $this->assertSame('CHECK_IN_SUCCESS', $allowed['code']);
        $this->assertSame('hadir', $allowed['status']);
    }

    public function test_check_in_is_rejected_before_rule_start_time(): void
    {
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $student = Student::query()->where('is_active', true)->firstOrFail();
        $monday = '2026-08-03';

        TeachingSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 1, // Senin
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
        ]);

        // Teacher rule starts 06:45, student rule starts 07:00
        $teacherEarly = $this->service->processScan(
            $teacher->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 06:30:00", 'Asia/Jakarta')
        );
        $this->assertFalse($teacherEarly['ok']);
        $this->assertSame(422, $teacherEarly['httpStatus']);
        $this->assertSame('BEFORE_CHECKIN_TIME', $teacherEarly['code']);
        $this->assertStringContainsString('06:45', $teacherEarly['message']);

        $studentEarly = $this->service->processScan(
            $student->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 06:55:00", 'Asia/Jakarta')
        );
        $this->assertFalse($studentEarly['ok']);
        $this->assertSame(422, $studentEarly['httpStatus']);
        $this->assertSame('BEFORE_CHECKIN_TIME', $studentEarly['code']);
        $this->assertStringContainsString('07:00', $studentEarly['message']);

        // At the exact start time, scan is accepted
        $teacherOnTime = $this->service->processScan(
            $teacher->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 06:45:00", 'Asia/Jakarta')
        );
        $this->assertTrue($teacherOnTime['ok']);
        $this->assertSame('hadir', $teacherOnTime['status']);
    }

    public function test_sakit_conflict_cutoff_and_alpa_override_with_audit_log(): void
    {
        $students = Student::query()->where('is_active', true)->take(3)->get();
        $tuesday = '2026-08-04';

        // Student 0: recorded Sakit -> 409 conflict
        Attendance::create([
            'date' => $tuesday,
            'attendable_type' => 'student',
            'attendable_id' => $students[0]->id,
            'status' => 'sakit',
            'recorded_by' => $this->piket->id,
        ]);
        $conflict = $this->service->processScan(
            $students[0]->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$tuesday} 07:10:00", 'Asia/Jakarta')
        );
        $this->assertSame(409, $conflict['httpStatus']);
        $this->assertSame('STATUS_CONFLICT', $conflict['code']);

        // Student 1: past cutoff 10:30 -> 422 cutoff exceeded
        $cutoff = $this->service->processScan(
            $students[1]->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$tuesday} 10:35:00", 'Asia/Jakarta')
        );
        $this->assertSame(422, $cutoff['httpStatus']);
        $this->assertSame('CUTOFF_EXCEEDED', $cutoff['code']);

        // Student 2: pre-marked Alpa -> scan at 07:20 overrides Alpa -> Terlambat + audit log
        $alpaRec = Attendance::create([
            'date' => $tuesday,
            'attendable_type' => 'student',
            'attendable_id' => $students[2]->id,
            'status' => 'alpa',
            'recorded_by' => $this->piket->id,
        ]);
        $override = $this->service->processScan(
            $students[2]->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$tuesday} 07:20:00", 'Asia/Jakarta')
        );
        $this->assertTrue($override['ok']);
        $this->assertSame('terlambat', $override['status']);
        $this->assertDatabaseHas('attendances', [
            'id' => $alpaRec->id,
            'status' => 'terlambat',
            'check_in' => '07:20:00',
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'attendance_id' => $alpaRec->id,
            'action' => 'alpa_override',
        ]);
    }

    public function test_reactivating_teacher_or_linked_account_restores_scan_eligibility(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $teacher = Teacher::query()->where('is_active', true)->whereHas('user')->firstOrFail();
        $linkedUser = User::query()->where('teacher_id', $teacher->id)->firstOrFail();
        $monday = '2026-08-03';

        TeachingSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 1, // Senin
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
        ]);

        // Data lama: jabatan guru aktif masih mengandung akhiran "(Nonaktif)"
        $teacher->update(['position' => 'Guru Matematika (Nonaktif)']);

        // Nonaktifkan guru: akun tertaut ikut nonaktif dan scan ditolak
        $this->actingAs($admin)
            ->post("/teachers/{$teacher->id}/toggle-active")
            ->assertRedirect();
        $this->assertFalse($teacher->fresh()->is_active);
        $this->assertFalse($linkedUser->fresh()->is_active);

        $blocked = $this->service->processScan(
            $teacher->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 07:00:00", 'Asia/Jakarta')
        );
        $this->assertFalse($blocked['ok']);
        $this->assertSame('INACTIVE_ENTITY', $blocked['code']);

        // Aktifkan kembali dari menu akun pengguna: status guru ikut aktif dan scan berhasil
        $this->actingAs($admin)
            ->post("/users/{$linkedUser->id}/toggle-active")
            ->assertRedirect();
        $this->assertTrue($linkedUser->fresh()->is_active);
        $this->assertTrue($teacher->fresh()->is_active);

        $allowed = $this->service->processScan(
            $teacher->qr_token,
            $this->piket,
            CarbonImmutable::parse("{$monday} 07:00:00", 'Asia/Jakarta')
        );
        $this->assertTrue($allowed['ok']);
        $this->assertSame('CHECK_IN_SUCCESS', $allowed['code']);
        // Notifikasi scan guru aktif tidak menampilkan akhiran "(Nonaktif)"
        $this->assertSame('Guru Matematika', $allowed['entityRoleLabel']);
    }

    public function test_toggling_teacher_status_syncs_linked_user_account_both_ways(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $teacher = Teacher::query()->where('is_active', true)->whereHas('user')->firstOrFail();
        $linkedUser = User::query()->where('teacher_id', $teacher->id)->firstOrFail();
        $teacher->update(['position' => 'Guru Bahasa Inggris (Nonaktif)']);

        // Nonaktifkan guru -> akun ikut nonaktif
        $this->actingAs($admin)->post("/teachers/{$teacher->id}/toggle-active")->assertRedirect();
        $this->assertFalse($teacher->fresh()->is_active);
        $this->assertFalse($linkedUser->fresh()->is_active);

        // Aktifkan guru -> akun ikut aktif kembali dan akhiran "(Nonaktif)" pada jabatan dibersihkan
        $this->actingAs($admin)->post("/teachers/{$teacher->id}/toggle-active")->assertRedirect();
        $this->assertTrue($teacher->fresh()->is_active);
        $this->assertTrue($linkedUser->fresh()->is_active);
        $this->assertSame('Guru Bahasa Inggris', $teacher->fresh()->position);

        // Nonaktifkan akun -> guru ikut nonaktif
        $this->actingAs($admin)->post("/users/{$linkedUser->id}/toggle-active")->assertRedirect();
        $this->assertFalse($linkedUser->fresh()->is_active);
        $this->assertFalse($teacher->fresh()->is_active);
    }

    public function test_kiosk_api_endpoint_requires_auth_and_validates_payload(): void
    {
        $this->postJson('/api/attendance/scan', ['qr_token' => 'ANY'])->assertStatus(401);

        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $this->actingAs($this->piket);

        $this->postJson('/api/attendance/scan', ['qr_token' => 'NOT-FOUND'])
            ->assertStatus(404)
            ->assertJson(['code' => 'INVALID_TOKEN']);

        $this->getJson('/api/attendance/today')
            ->assertOk()
            ->assertJsonStructure(['today', 'attendances']);
    }
}
