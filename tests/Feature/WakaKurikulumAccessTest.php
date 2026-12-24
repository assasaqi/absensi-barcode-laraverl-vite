<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\TeachingSchedule;
use App\Models\TeacherPicketSchedule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WakaKurikulumAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $waka;

    private Teacher $wakaTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->wakaTeacher = Teacher::query()->where('name', 'like', 'Dewi Lestari%')->firstOrFail();
        $this->wakaTeacher->update(['additional_tasks' => ['Waka Kurikulum']]);
        $this->waka = User::query()->where('role', 'guru')->firstOrFail();
    }

    public function test_waka_kurikulum_can_access_schedules_and_teacher_data_with_limited_edit(): void
    {
        $this->actingAs($this->waka)
            ->get('/teachers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MasterDataPage')
                ->where('auth.user.isWakaKurikulum', true)
                ->where('initialTab', 'teachers')
                ->has('teachers', 5)
                ->has('students', 0)
                ->has('classes', 0));

        $this->actingAs($this->waka)->get('/teaching-schedules')->assertOk();
        $this->actingAs($this->waka)->get('/teaching-schedules/recap')->assertOk();
        $this->actingAs($this->waka)->get('/picket-schedules')->assertOk();

        $targetTeacher = Teacher::query()->where('id', '!=', $this->wakaTeacher->id)->orderBy('id')->firstOrFail();
        $originalTeacher = $targetTeacher->only(['name', 'nip', 'nuptk', 'phone', 'is_active']);
        $targetAccount = $targetTeacher->user()->firstOrFail();
        $originalAccount = $targetAccount->only(['name', 'username', 'role', 'password', 'kiosk_pin_hash']);

        // Hanya jabatan dan tugas tambahan yang boleh berubah, termasuk akun guru tidak dapat diubah.
        $this->actingAs($this->waka)
            ->put("/teachers/{$targetTeacher->id}", [
                'name' => 'Nama Diubah Paksa',
                'nip' => '999999999999999999',
                'nuptk' => '0000000000000000',
                'phone' => '080000000000',
                'is_active' => false,
                'role' => 'admin',
                'password' => 'hacked123',
                'kiosk_pin' => '9999',
                'position' => 'Wakil Kepala Madrasah',
                'additional_tasks' => ['Waka Kesiswaan'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $targetTeacher->refresh();
        $this->assertSame('Wakil Kepala Madrasah', $targetTeacher->position);
        $this->assertSame(['Waka Kesiswaan'], $targetTeacher->additional_tasks);
        $this->assertSame($originalTeacher['name'], $targetTeacher->name);
        $this->assertSame($originalTeacher['nip'], $targetTeacher->nip);
        $this->assertSame($originalTeacher['nuptk'], $targetTeacher->nuptk);
        $this->assertSame($originalTeacher['phone'], $targetTeacher->phone);
        $this->assertSame($originalTeacher['is_active'], $targetTeacher->is_active);

        $targetAccount->refresh();
        $this->assertSame($originalAccount['name'], $targetAccount->name);
        $this->assertSame($originalAccount['username'], $targetAccount->username);
        $this->assertSame($originalAccount['role'], $targetAccount->role);
        $this->assertSame($originalAccount['password'], $targetAccount->password);
        $this->assertSame($originalAccount['kiosk_pin_hash'], $targetAccount->kiosk_pin_hash);
        $this->assertFalse(Hash::check('hacked123', $targetAccount->password));

        // Waka Kurikulum dapat mengelola seluruh jadwal mengajar.
        $this->actingAs($this->waka)
            ->post('/teaching-schedules', [
                'teacher_id' => $targetTeacher->id,
                'day_of_week' => 2,
                'mapel' => 'Informatika',
                'kelas' => 'VII-A',
                'jam_ke' => ['Jam ke-1'],
                'keterangan' => 'Lab Komputer',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $schedule = TeachingSchedule::query()->firstOrFail();

        $this->actingAs($this->waka)
            ->put("/teaching-schedules/{$schedule->id}", [
                'teacher_id' => $this->wakaTeacher->id,
                'day_of_week' => 4,
                'mapel' => 'Matematika',
                'kelas' => 'VIII-B',
                'jam_ke' => ['Jam ke-3'],
                'keterangan' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('teaching_schedules', [
            'id' => $schedule->id,
            'teacher_id' => $this->wakaTeacher->id,
            'day_of_week' => 4,
            'mapel' => 'Matematika',
            'kelas' => 'VIII-B',
        ]);

        $this->actingAs($this->waka)
            ->delete("/teaching-schedules/{$schedule->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('teaching_schedules', ['id' => $schedule->id]);

        // Waka Kurikulum dapat mengelola seluruh jadwal piket.
        $this->actingAs($this->waka)
            ->post('/picket-schedules', [
                'teacher_id' => $this->wakaTeacher->id,
                'day_of_week' => 1,
                'jam_masuk' => '07:00',
                'jam_pulang' => '12:00',
                'kegiatan' => 'Piket gerbang madrasah',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $picket = TeacherPicketSchedule::query()->firstOrFail();

        $this->actingAs($this->waka)
            ->put("/picket-schedules/{$picket->id}", [
                'teacher_id' => $targetTeacher->id,
                'day_of_week' => 3,
                'jam_masuk' => '07:30',
                'jam_pulang' => '13:00',
                'kegiatan' => 'Piket kantor',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('teacher_picket_schedules', [
            'id' => $picket->id,
            'teacher_id' => $targetTeacher->id,
            'day_of_week' => 3,
            'kegiatan' => 'Piket kantor',
        ]);

        $this->actingAs($this->waka)
            ->delete("/picket-schedules/{$picket->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('teacher_picket_schedules', ['id' => $picket->id]);
    }

    public function test_waka_kurikulum_cannot_access_other_master_data_or_admin_actions(): void
    {
        $teacher = Teacher::query()->where('id', '!=', $this->wakaTeacher->id)->firstOrFail();

        $this->actingAs($this->waka)->get('/students')->assertForbidden();
        $this->actingAs($this->waka)->get('/classes')->assertForbidden();
        $this->actingAs($this->waka)->get('/cards')->assertForbidden();
        $this->actingAs($this->waka)->get('/settings/school')->assertForbidden();
        $this->actingAs($this->waka)->get('/kiosk')->assertForbidden();
        $this->actingAs($this->waka)->get('/import-template/teachers')->assertForbidden();
        $this->actingAs($this->waka)->post('/import-excel/teachers')->assertForbidden();

        $this->actingAs($this->waka)
            ->post('/teachers', [
                'name' => 'Guru Baru Tidak Boleh',
                'position' => 'Guru Mata Pelajaran',
            ])
            ->assertForbidden();
        $this->actingAs($this->waka)
            ->delete("/teachers/{$teacher->id}")
            ->assertForbidden();
        $this->actingAs($this->waka)
            ->post("/teachers/{$teacher->id}/toggle-active")
            ->assertForbidden();
        $this->actingAs($this->waka)
            ->post("/teachers/{$teacher->id}/account", [
                'role' => 'guru',
                'password' => 'secret123',
            ])
            ->assertForbidden();
        $this->actingAs($this->waka)
            ->post("/teachers/{$teacher->id}/regenerate-qr")
            ->assertForbidden();
        $this->actingAs($this->waka)
            ->get("/teachers/{$teacher->id}/qr-card.jpg")
            ->assertForbidden();

        $this->assertDatabaseHas('teachers', ['id' => $teacher->id]);
    }

    public function test_guru_without_waka_kurikulum_task_keeps_restricted_access(): void
    {
        $this->wakaTeacher->update(['additional_tasks' => ['Waka Kesiswaan']]);

        $teacher = Teacher::query()->where('id', '!=', $this->wakaTeacher->id)->firstOrFail();

        $this->actingAs($this->waka)->get('/teachers')->assertForbidden();
        $this->actingAs($this->waka)->put("/teachers/{$teacher->id}", [
            'position' => 'Guru Mata Pelajaran',
            'additional_tasks' => [],
        ])->assertForbidden();
        $this->actingAs($this->waka)->get('/teaching-schedules')->assertForbidden();
        $this->actingAs($this->waka)->get('/teaching-schedules/recap')->assertForbidden();
        $this->actingAs($this->waka)->get('/picket-schedules')->assertForbidden();
        $this->actingAs($this->waka)->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1'],
        ])->assertForbidden();
        $this->actingAs($this->waka)->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
        ])->assertForbidden();
    }

    public function test_waka_kurikulum_access_works_for_linked_wali_kelas_account_too(): void
    {
        $wali = User::query()->where('role', 'wali_kelas')->firstOrFail();
        $wali->teacher->update(['additional_tasks' => ['Waka Kurikulum']]);

        $this->actingAs($wali->fresh())
            ->get('/teachers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('initialTab', 'teachers'));

        $this->actingAs($wali->fresh())->get('/teaching-schedules')->assertOk();
        $this->actingAs($wali->fresh())->get('/picket-schedules')->assertOk();
    }

    public function test_admin_can_still_manage_teacher_data_fully(): void
    {
        $teacher = Teacher::query()->where('id', '!=', $this->wakaTeacher->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->put("/teachers/{$teacher->id}", [
                'name' => 'Nama Diperbarui Admin',
                'nip' => $teacher->nip,
                'nuptk' => $teacher->nuptk,
                'phone' => $teacher->phone,
                'position' => 'Guru Bahasa Indonesia',
                'additional_tasks' => ['Waka Humas'],
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $teacher->refresh();
        $this->assertSame('Nama Diperbarui Admin', $teacher->name);
        $this->assertSame('Guru Bahasa Indonesia', $teacher->position);
        $this->assertSame(['Waka Humas'], $teacher->additional_tasks);
    }

    public function test_waka_kurikulum_cannot_grant_or_revoke_waka_kurikulum_privilege(): void
    {
        $otherTeacher = Teacher::query()->where('id', '!=', $this->wakaTeacher->id)->firstOrFail();

        // Waka Kurikulum tidak boleh mengangkat guru lain menjadi Waka Kurikulum
        $this->actingAs($this->waka)
            ->put("/teachers/{$otherTeacher->id}", [
                'position' => $otherTeacher->position ?: 'Guru',
                'additional_tasks' => ['Waka Kurikulum'],
            ])
            ->assertSessionHasErrors('additional_tasks');

        $this->assertNotContains('Waka Kurikulum', $otherTeacher->fresh()->additionalTaskLabels());

        // Waka Kurikulum tidak boleh mencabut label Waka Kurikulum
        $this->actingAs($this->waka)
            ->put("/teachers/{$this->wakaTeacher->id}", [
                'position' => $this->wakaTeacher->position ?: 'Guru',
                'additional_tasks' => ['Guru Piket'],
            ])
            ->assertSessionHasErrors('additional_tasks');

        $this->assertContains('Waka Kurikulum', $this->wakaTeacher->fresh()->additionalTaskLabels());
    }
}
