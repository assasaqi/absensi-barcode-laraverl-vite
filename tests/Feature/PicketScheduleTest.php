<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\TeacherPicketSchedule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PicketScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $piket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->piket = User::query()->where('role', 'piket')->firstOrFail();
    }

    public function test_admin_can_manage_picket_schedule_while_piket_is_read_only(): void
    {
        $teacher = Teacher::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $otherTeacher = Teacher::query()
            ->where('is_active', true)
            ->where('id', '!=', $teacher->id)
            ->orderBy('id')
            ->firstOrFail();

        foreach ([$this->admin, $this->piket] as $user) {
            $this->actingAs($user)
                ->get('/picket-schedules')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('PicketSchedulePage')
                    ->has('schedules', 0)
                    ->has('teachers', 5)
                    ->has('kegiatanOptions'));
        }

        // Petugas piket hanya boleh melihat jadwal piket.
        $this->actingAs($this->piket)
            ->post('/picket-schedules', [
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
                'jam_masuk' => '07:00',
                'jam_pulang' => '12:00',
                'kegiatan' => 'Piket gerbang madrasah',
            ])
            ->assertForbidden();
        $this->assertSame(0, TeacherPicketSchedule::query()->count());

        $this->actingAs($this->admin)
            ->post('/picket-schedules', [
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
                'jam_masuk' => '07:00',
                'jam_pulang' => '12:00',
                'kegiatan' => 'Piket gerbang madrasah',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('teacher_picket_schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'jam_masuk' => '07:00',
            'jam_pulang' => '12:00',
            'kegiatan' => 'Piket gerbang madrasah',
        ]);

        $schedule = TeacherPicketSchedule::query()->firstOrFail();

        $this->actingAs($this->piket)
            ->put("/picket-schedules/{$schedule->id}", [
                'teacher_id' => $otherTeacher->id,
                'day_of_week' => 3,
                'jam_masuk' => '07:30',
                'jam_pulang' => '13:00',
                'kegiatan' => 'Piket kantor',
            ])
            ->assertForbidden();
        $this->actingAs($this->piket)
            ->delete("/picket-schedules/{$schedule->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('teacher_picket_schedules', [
            'id' => $schedule->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'jam_masuk' => '07:00',
            'jam_pulang' => '12:00',
            'kegiatan' => 'Piket gerbang madrasah',
        ]);

        $this->actingAs($this->admin)
            ->get('/picket-schedules')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PicketSchedulePage')
                ->where('schedules.0.jamMasuk', '07:00')
                ->where('schedules.0.jamPulang', '12:00')
                ->where('schedules.0.kegiatan', 'Piket gerbang madrasah'));

        $this->actingAs($this->admin)
            ->put("/picket-schedules/{$schedule->id}", [
                'teacher_id' => $otherTeacher->id,
                'day_of_week' => 3,
                'jam_masuk' => '07:30',
                'jam_pulang' => '13:00',
                'kegiatan' => 'Piket kantor',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('teacher_picket_schedules', [
            'id' => $schedule->id,
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 3,
            'jam_masuk' => '07:30',
            'jam_pulang' => '13:00',
            'kegiatan' => 'Piket kantor',
        ]);

        $this->actingAs($this->admin)
            ->delete("/picket-schedules/{$schedule->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('teacher_picket_schedules', ['id' => $schedule->id]);
    }

    public function test_duplicate_teacher_on_same_day_is_rejected(): void
    {
        $this->actingAs($this->admin);
        $teacher = Teacher::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $this->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
        ])->assertSessionHasNoErrors();

        $this->from('/picket-schedules')->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
        ])->assertRedirect('/picket-schedules')->assertSessionHasErrors('teacher_id');

        $this->assertSame(1, TeacherPicketSchedule::query()->count());

        // Hari berbeda tetap diperbolehkan.
        $this->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 4,
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, TeacherPicketSchedule::query()->count());

        // Hari di luar Senin–Sabtu dan guru tidak dikenal ditolak.
        $this->post('/picket-schedules', [
            'teacher_id' => 999999,
            'day_of_week' => 9,
        ])->assertSessionHasErrors(['teacher_id', 'day_of_week']);

        // Format jam harus HH:MM dan jam pulang tidak boleh mendahului jam masuk.
        $this->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 5,
            'jam_masuk' => '07.00',
        ])->assertSessionHasErrors('jam_masuk');

        $this->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 5,
            'jam_masuk' => '10:00',
            'jam_pulang' => '09:00',
        ])->assertSessionHasErrors('jam_pulang');

        // Kegiatan harus berasal dari daftar yang tersedia.
        $this->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 6,
            'kegiatan' => 'Kegiatan bebas di luar daftar',
        ])->assertSessionHasErrors('kegiatan');
    }

    public function test_other_roles_cannot_access_or_modify_picket_schedule(): void
    {
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();

        foreach (['wali_kelas', 'guru'] as $role) {
            $user = User::query()->where('role', $role)->firstOrFail();

            $this->actingAs($user)->get('/picket-schedules')->assertForbidden();
            $this->actingAs($user)->post('/picket-schedules', [
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
            ])->assertForbidden();
        }

        $this->assertSame(0, TeacherPicketSchedule::query()->count());
    }

    public function test_guru_portal_only_shows_own_picket_schedule(): void
    {
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $teacher = $guru->teacher;
        $this->assertNotNull($teacher);

        $otherTeacher = Teacher::query()
            ->where('is_active', true)
            ->where('id', '!=', $teacher->id)
            ->firstOrFail();

        TeacherPicketSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
        ]);
        TeacherPicketSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 3,
        ]);
        TeacherPicketSchedule::create([
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 2,
        ]);

        $this->actingAs($guru)
            ->get('/guru/schedule')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GuruPage')
                ->has('picketSchedules', 2)
                ->where('picketSchedules.0.dayOfWeek', 1)
                ->where('picketSchedules.1.dayOfWeek', 3));
    }
}
