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

    public function test_admin_can_access_teaching_schedule_menu_and_recap_while_piket_only_gets_recap(): void
    {
        $piket = User::query()->where('role', 'piket')->firstOrFail();

        $this->actingAs($this->admin)
            ->get('/teaching-schedules')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingSchedulePage')
                ->has('schedules', 0)
                ->has('teachers', 5)
                ->has('classes', 2));

        $this->actingAs($this->admin)
            ->get('/teaching-schedules/recap')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingScheduleRecapPage')
                ->has('recap', 5));

        // Petugas piket hanya boleh melihat Rekap Jadwal Mengajar, bukan kelola jadwal.
        $this->actingAs($piket)->get('/teaching-schedules')->assertForbidden();
        $this->actingAs($piket)
            ->get('/teaching-schedules/recap')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingScheduleRecapPage')
                ->has('recap', 5));

        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();

        foreach (['wali_kelas', 'guru', 'piket'] as $role) {
            $user = User::query()->where('role', $role)->firstOrFail();
            if ($role !== 'piket') {
                $this->actingAs($user)->get('/teaching-schedules')->assertForbidden();
                $this->actingAs($user)->get('/teaching-schedules/recap')->assertForbidden();
            }
            $this->actingAs($user)->post('/teaching-schedules', [
                'teacher_id' => $teacher->id,
                'day_of_week' => 1,
                'mapel' => 'Matematika',
                'kelas' => 'VII-A',
                'jam_ke' => ['Jam ke-1'],
            ])->assertForbidden();
        }

        $this->assertSame(0, TeachingSchedule::query()->count());
    }

    public function test_teaching_schedule_page_integrates_teacher_positions_from_master_data(): void
    {
        $teacher = Teacher::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $teacher->update(['position' => 'Wakil Kepala Madrasah']);

        TeachingSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
        ]);

        $this->actingAs($this->admin)
            ->get('/teaching-schedules')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingSchedulePage')
                ->where('schedules.0.teacherPosition', 'Wakil Kepala Madrasah')
                ->where('teachers', function ($teachers) use ($teacher): bool {
                    $row = collect($teachers)->firstWhere('id', $teacher->id);

                    return is_array($row) && $row['position'] === 'Wakil Kepala Madrasah';
                })
            );

        // Perubahan jabatan di Data Guru langsung tercermin di jadwal mengajar.
        $teacher->update(['position' => 'Kepala Madrasah']);

        $this->actingAs($this->admin)
            ->get('/teaching-schedules')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('schedules.0.teacherPosition', 'Kepala Madrasah')
                ->where('teachers', function ($teachers) use ($teacher): bool {
                    $row = collect($teachers)->firstWhere('id', $teacher->id);

                    return is_array($row) && $row['position'] === 'Kepala Madrasah';
                })
            );
    }

    public function test_piket_cannot_create_update_or_delete_teaching_schedule(): void
    {
        $piket = User::query()->where('role', 'piket')->firstOrFail();
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $otherTeacher = Teacher::query()->where('is_active', true)->where('id', '!=', $teacher->id)->firstOrFail();

        $schedule = TeachingSchedule::create([
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Informatika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
            'keterangan' => 'Awal',
        ]);

        $this->actingAs($piket);

        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-3'],
        ])->assertForbidden();

        $this->put("/teaching-schedules/{$schedule->id}", [
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 4,
            'mapel' => 'Matematika',
            'kelas' => 'VIII-B',
            'jam_ke' => ['Jam ke-3'],
            'keterangan' => 'Diubah piket',
        ])->assertForbidden();

        $this->delete("/teaching-schedules/{$schedule->id}")->assertForbidden();

        $this->assertSame(1, TeachingSchedule::query()->count());
        $this->assertDatabaseHas('teaching_schedules', [
            'id' => $schedule->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'mapel' => 'Informatika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
            'keterangan' => 'Awal',
        ]);
    }

    public function test_admin_can_view_teaching_schedule_recap_with_classes_and_total_hours(): void
    {
        $teachers = Teacher::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $first = $teachers[0];
        $second = $teachers[1];

        // Guru pertama: dua kelas, tiga mata pelajaran, total 7 jam per minggu.
        TeachingSchedule::create([
            'teacher_id' => $first->id,
            'day_of_week' => 3,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-3',
        ]);
        TeachingSchedule::create([
            'teacher_id' => $first->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => ' vii-a ',
            'jam_ke' => 'Jam ke-1, Jam ke-2',
        ]);
        TeachingSchedule::create([
            'teacher_id' => $first->id,
            'day_of_week' => 2,
            'mapel' => 'Informatika',
            'kelas' => 'VIII-B',
            'jam_ke' => 'Jam ke-5, Jam ke-6, Jam ke-7, Jam ke-8',
        ]);

        // Guru kedua: satu kelas, satu mapel, 1 jam per minggu.
        TeachingSchedule::create([
            'teacher_id' => $second->id,
            'day_of_week' => 4,
            'mapel' => 'Bahasa Indonesia',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
        ]);

        $this->actingAs($this->admin)
            ->get('/teaching-schedules/recap')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingScheduleRecapPage')
                ->has('recap', 5)
                ->where('recap.0.teacherId', $first->id)
                ->where('recap.0.teacherName', $first->name)
                ->where('recap.0.teacherNip', $first->nip)
                ->where('recap.0.teacherPosition', $first->positionLabel())
                ->where('recap.0.teacherActive', true)
                ->where('recap.0.totalHours', 7)
                ->where('recap.0.classCount', 2)
                ->where('recap.0.subjectCount', 2)
                ->has('recap.0.classes', 2)
                ->where('recap.0.classes.0.name', 'VII-A')
                ->where('recap.0.classes.0.totalHours', 3)
                ->has('recap.0.classes.0.subjects', 1)
                ->where('recap.0.classes.0.subjects.0.mapel', 'Matematika')
                ->where('recap.0.classes.0.subjects.0.hours', 3)
                ->where('recap.0.classes.0.subjects.0.days', ['Senin', 'Rabu'])
                ->where('recap.0.classes.1.name', 'VIII-B')
                ->where('recap.0.classes.1.totalHours', 4)
                ->where('recap.0.classes.1.subjects.0.mapel', 'Informatika')
                ->where('recap.0.classes.1.subjects.0.hours', 4)
                ->where('recap.0.classes.1.subjects.0.days', ['Selasa'])
                ->where('recap.1.teacherId', $second->id)
                ->where('recap.1.totalHours', 1)
                ->where('recap.1.classCount', 1)
                ->where('recap.1.classes.0.name', 'VII-A')
                ->where('recap.1.classes.0.subjects.0.mapel', 'Bahasa Indonesia')
                ->where('recap.2.totalHours', 0)
                ->where('recap.2.classCount', 0)
                ->where('recap.2.classes', []));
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

    public function test_saving_schedule_fills_generic_teacher_position_but_keeps_specific_positions(): void
    {
        $this->actingAs($this->admin);

        $generic = Teacher::query()->create([
            'nip' => '199901012024011001',
            'name' => 'Guru Baru, S.Pd',
            'position' => 'Guru Mata Pelajaran',
            'is_active' => true,
        ]);
        $structural = Teacher::query()->create([
            'nip' => '198001012005011001',
            'name' => 'Kepala Madrasah, M.Pd',
            'position' => 'Kepala Madrasah',
            'is_active' => true,
        ]);

        $this->post('/teaching-schedules', [
            'teacher_id' => $generic->id,
            'day_of_week' => 1,
            'mapel' => 'Informatika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1'],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('Guru Informatika', $generic->fresh()->position);

        // Update jadwal ke guru dengan jabatan struktural: jabatan tidak ditimpa.
        $schedule = TeachingSchedule::query()->firstOrFail();
        $this->put("/teaching-schedules/{$schedule->id}", [
            'teacher_id' => $structural->id,
            'day_of_week' => 2,
            'mapel' => 'Fikih',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-2'],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('Kepala Madrasah', $structural->fresh()->position);
    }

    public function test_empty_teacher_position_is_filled_with_inactive_suffix_preserved(): void
    {
        $this->actingAs($this->admin);

        $empty = Teacher::query()->create([
            'nip' => '199901012024011009',
            'name' => 'Guru Kosong, S.Pd',
            'position' => '',
            'is_active' => true,
        ]);
        $inactive = Teacher::query()->create([
            'nip' => '199901012024011010',
            'name' => 'Guru Nonaktif, S.Pd',
            'position' => 'Guru (Nonaktif)',
            'is_active' => false,
        ]);

        $empty->syncPositionFromMapel('Bahasa Arab');
        $inactive->syncPositionFromMapel('Seni Budaya');

        $this->assertSame('Guru Bahasa Arab', $empty->fresh()->position);
        $this->assertSame('Guru Seni Budaya (Nonaktif)', $inactive->fresh()->position);
    }

    public function test_backfill_migration_syncs_generic_positions_from_existing_schedules(): void
    {
        $teachers = Teacher::query()->where('is_active', true)->orderBy('id')->take(2)->get();
        $first = $teachers[0];
        $second = $teachers[1];

        $first->update(['position' => 'Guru Mata Pelajaran']);
        $second->update(['position' => 'Kepala Madrasah']);

        TeachingSchedule::create([
            'teacher_id' => $first->id,
            'day_of_week' => 1,
            'mapel' => 'Bahasa Arab',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-1',
        ]);
        TeachingSchedule::create([
            'teacher_id' => $second->id,
            'day_of_week' => 2,
            'mapel' => 'Fikih',
            'kelas' => 'VII-A',
            'jam_ke' => 'Jam ke-2',
        ]);

        $migration = require database_path('migrations/2026_12_18_000002_sync_teacher_positions_from_schedules.php');
        $migration->up();

        $this->assertSame('Guru Bahasa Arab', $first->fresh()->position);
        $this->assertSame('Kepala Madrasah', $second->fresh()->position);
    }
}
