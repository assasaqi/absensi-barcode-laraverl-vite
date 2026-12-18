<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Teacher;
use App\Models\TeachingSchedule;
use App\Models\User;
use App\Services\GenerateAlpaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeachingScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
    }

    public function test_only_admin_can_access_teaching_schedule_menu(): void
    {
        $this->actingAs($this->admin)
            ->get('/teaching-schedules')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingSchedulePage')
                ->has('schedules', 0)
                ->has('teachers', 5)
                ->has('classes', 2));

        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();

        foreach (['piket', 'wali_kelas', 'guru'] as $role) {
            $user = User::query()->where('role', $role)->firstOrFail();
            $this->actingAs($user)->get('/teaching-schedules')->assertForbidden();
            $this->actingAs($user)->post('/teaching-schedules', [
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
                'mapel' => 'Matematika',
            ])->assertForbidden();
        }

        $this->assertSame(0, TeachingSchedule::query()->count());
    }

    public function test_admin_can_create_update_and_delete_teaching_schedule(): void
    {
        $this->actingAs($this->admin);
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $otherTeacher = Teacher::query()->where('is_active', true)->where('id', '!=', $teacher->id)->firstOrFail();

        // Create
        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1', 'Jam ke-2'],
            'keterangan' => 'Ruang 1',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('teaching_schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1, Jam ke-2',
            'keterangan' => 'Ruang 1',
        ]);

        $schedule = TeachingSchedule::query()->firstOrFail();

        // Update (urutan jam ke dirapikan otomatis)
        $this->put("/teaching-schedules/{$schedule->id}", [
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 3,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-3', 'Jam ke-1'],
            'keterangan' => '',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('teaching_schedules', [
            'id' => $schedule->id,
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 3,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => 'VIII-B',
            'jam_ke' => 'Jam ke-1, Jam ke-3',
            'keterangan' => null,
        ]);

        // Validation
        $this->post('/teaching-schedules', [
            'teacher_id' => 999999,
            'day_of_week' => 9,
            'mapel' => '',
            'kelas' => '',
            'jam_ke' => ['Jam ke-9'],
        ])->assertSessionHasErrors(['teacher_id', 'day_of_week', 'mapel', 'kelas', 'jam_ke.0']);

        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
        ])->assertSessionHasErrors(['kelas', 'jam_ke']);

        $this->assertSame(1, TeachingSchedule::query()->count());

        // Delete
        $this->delete("/teaching-schedules/{$schedule->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('teaching_schedules', ['id' => $schedule->id]);
    }

    public function test_schedule_conflicting_with_same_teacher_is_rejected(): void
    {
        $this->actingAs($this->admin);
        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->get();
        $teacher = $teachers[0];
        $otherTeacher = $teachers[1];

        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1', 'Jam ke-2'],
        ])->assertRedirect()->assertSessionHas('success');

        // Bentrok guru: guru sama, hari sama, jam beririsan (Jam ke-2), beda kelas.
        $this->from('/teaching-schedules')->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Ilmu Pengetahuan Alam (IPA)',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-2', 'Jam ke-3'],
        ])->assertRedirect('/teaching-schedules')->assertSessionHasErrors('bentrok');

        $this->assertSame(1, TeachingSchedule::query()->count());
        $error = (string) session('errors')->first('bentrok');
        $this->assertStringContainsString('Bentrok Guru', $error);
        $this->assertStringContainsString('Jam ke-2', $error);

        // Guru sama, hari sama, jam tidak beririsan → boleh.
        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Ilmu Pengetahuan Alam (IPA)',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-3'],
        ])->assertSessionHasNoErrors();

        // Guru sama, hari berbeda, jam sama → boleh.
        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Ilmu Pengetahuan Alam (IPA)',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1'],
        ])->assertSessionHasNoErrors();

        // Guru lain, kelas berbeda, jam sama → boleh.
        $this->post('/teaching-schedules', [
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 1,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-1'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(4, TeachingSchedule::query()->count());
    }

    public function test_schedule_conflicting_with_same_class_is_rejected(): void
    {
        $this->actingAs($this->admin);
        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->get();
        $first = $teachers[0];
        $second = $teachers[1];

        $this->post('/teaching-schedules', [
            'teacher_id' => $first->id,
            'day_of_week' => 3,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1', 'Jam ke-2'],
        ])->assertSessionHasNoErrors();

        // Bentrok kelas: guru berbeda, kelas sama (beda huruf besar/spasi), jam beririsan.
        $this->from('/teaching-schedules')->post('/teaching-schedules', [
            'teacher_id' => $second->id,
            'day_of_week' => 3,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => ' vii-a ',
            'jam_ke' => ['Jam ke-2'],
        ])->assertRedirect('/teaching-schedules')->assertSessionHasErrors('bentrok');

        $this->assertSame(1, TeachingSchedule::query()->count());
        $error = (string) session('errors')->first('bentrok');
        $this->assertStringContainsString('Bentrok Kelas', $error);
        $this->assertStringContainsString('Matematika', $error);
        $this->assertStringContainsString('Jam ke-2', $error);

        // Kelas sama, jam tidak beririsan → boleh.
        $this->post('/teaching-schedules', [
            'teacher_id' => $second->id,
            'day_of_week' => 3,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-3'],
        ])->assertSessionHasNoErrors();

        // Guru dan kelas sama-sama bentrok → kedua pesan muncul.
        $this->from('/teaching-schedules')->post('/teaching-schedules', [
            'teacher_id' => $first->id,
            'day_of_week' => 3,
            'mapel' => 'Ilmu Pengetahuan Alam (IPA)',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1'],
        ])->assertSessionHasErrors('bentrok');

        $bothError = (string) session('errors')->first('bentrok');
        $this->assertStringContainsString('Bentrok Guru', $bothError);
        $this->assertStringContainsString('Bentrok Kelas', $bothError);
        $this->assertSame(2, TeachingSchedule::query()->count());
    }

    public function test_updating_schedule_ignores_itself_when_checking_conflicts(): void
    {
        $this->actingAs($this->admin);
        $teacher = Teacher::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1', 'Jam ke-2'],
        ])->assertSessionHasNoErrors();

        $schedule = TeachingSchedule::query()->firstOrFail();

        // Geser jam pada jadwal yang sama tidak dianggap bentrok dengan dirinya sendiri.
        $this->put("/teaching-schedules/{$schedule->id}", [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-2', 'Jam ke-3'],
            'keterangan' => 'Pindah jam',
        ])->assertRedirect()->assertSessionHas('success');

        $schedule->refresh();
        $this->assertSame('Jam ke-2, Jam ke-3', $schedule->jam_ke);
        $this->assertSame('Pindah jam', $schedule->keterangan);

        // Tambah jadwal lain milik guru yang sama pada Jam ke-4.
        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Ilmu Pengetahuan Alam (IPA)',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-4'],
        ])->assertSessionHasNoErrors();

        // Update yang bentrok dengan jadwal lain tetap ditolak dan data lama tidak berubah.
        $this->from('/teaching-schedules')->put("/teaching-schedules/{$schedule->id}", [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-3', 'Jam ke-4'],
            'keterangan' => 'Bentrok',
        ])->assertSessionHasErrors('bentrok');

        $this->assertStringContainsString('Bentrok Guru', (string) session('errors')->first('bentrok'));

        $schedule->refresh();
        $this->assertSame('Jam ke-2, Jam ke-3', $schedule->jam_ke);
        $this->assertSame('Pindah jam', $schedule->keterangan);
    }

    public function test_generate_alpa_only_marks_teachers_with_schedule_on_that_day(): void
    {
        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->get();
        $scheduledTeacher = $teachers->first();
        $unscheduledTeacher = $teachers->last();

        TeachingSchedule::create([
            'teacher_id' => $scheduledTeacher->id,
            'day_of_week' => 3,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1, Jam ke-2',
        ]);

        // 2026-08-12 = Rabu operasional, belum ada presensi.
        $result = app(GenerateAlpaService::class)->generateForDate('2026-08-12', $this->admin->id);

        $this->assertFalse($result['skipped']);
        $this->assertSame(9, $result['createdCount']); // 1 guru berjadwal + 8 siswa aktif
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
        $this->assertSame(9, Attendance::query()->whereDate('date', '2026-08-12')->where('status', 'alpa')->count());
    }
}
