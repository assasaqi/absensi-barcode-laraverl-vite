<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KepalaMadrasahAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $kepala;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->kepala = User::query()->where('role', 'kepala_madrasah')->firstOrFail();
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
    }

    public function test_kepala_madrasah_login_redirects_to_dashboard(): void
    {
        $this->post('/login', [
            'username' => '196805121995121001',
            'password' => 'demo1234',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($this->kepala);
    }

    public function test_kepala_madrasah_can_access_read_only_monitoring_pages_and_exports(): void
    {
        $this->actingAs($this->kepala);

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('DashboardPage')
                ->where('auth.user.role', 'kepala_madrasah'));

        $this->getJson('/api/attendance/today')->assertOk();

        $this->get('/reports/daily?target=teacher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ReportsPage')
                ->where('activeReportTab', 'daily'));

        $this->get('/reports/daily?target=student')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ReportsPage'));

        $dailyPdf = $this->get('/reports/export?type=daily&target=teacher&format=pdf');
        $dailyPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $dailyPdf->headers->get('Content-Type'));

        $this->get('/reports/monthly?target=teacher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MonthlyReportPage'));

        $this->get('/reports/monthly?target=student')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MonthlyReportPage'));

        $monthlyPdf = $this->get('/reports/monthly/export?target=teacher&format=pdf');
        $monthlyPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $monthlyPdf->headers->get('Content-Type'));

        $this->get('/reports/logs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ReportsPage')
                ->where('activeReportTab', 'logs')
                ->has('logs', 2));

        $this->get('/teachers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MasterDataPage')
                ->where('initialTab', 'teachers')
                ->has('teachers', 5)
                ->where('teachers.0', fn ($teacher): bool => $teacher instanceof \Illuminate\Support\Collection
                    ? ! $teacher->has('account')
                    : (is_array($teacher) && ! array_key_exists('account', $teacher))));

        $this->get('/teaching-schedules/recap')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeachingScheduleRecapPage')
                ->has('recap', 5));

        $this->get('/picket-schedules')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('PicketSchedulePage'));
    }

    public function test_kepala_madrasah_cannot_access_management_or_mutation_routes(): void
    {
        $this->actingAs($this->kepala);

        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $originalPosition = $teacher->position;

        foreach ([
            '/kiosk',
            '/guru',
            '/students',
            '/classes',
            '/cards',
            '/cards/export-pdf?target=student',
            '/teaching-schedules',
            '/settings/school',
            '/settings/operational',
            '/settings/users',
            '/academic-years',
            '/attendance-rules',
            '/holidays',
        ] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->postJson('/kiosk/verify-exit', ['credential' => 'demo1234'])->assertForbidden();

        $this->post('/students', [
            'name' => 'Siswa Ditolak Kepala Madrasah',
            'gender' => 'L',
            'class_id' => 1,
        ])->assertForbidden();

        $this->post('/teachers', [
            'name' => 'Guru Ditolak Kepala Madrasah',
        ])->assertForbidden();

        $this->put("/teachers/{$teacher->id}", [
            'nip' => $teacher->nip,
            'name' => $teacher->name,
            'position' => 'Jabatan Diubah Paksa',
            'additional_tasks' => [],
        ])->assertForbidden();
        $this->assertSame($originalPosition, $teacher->fresh()->position);

        $this->delete("/teachers/{$teacher->id}")->assertForbidden();

        $this->post('/teaching-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'mapel' => 'Matematika',
            'kelas' => 'VII-A',
            'jam_ke' => ['Jam ke-1'],
        ])->assertForbidden();

        $this->post('/picket-schedules', [
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
        ])->assertForbidden();

        $this->post('/attendances/manual', [
            'date' => now()->toDateString(),
            'attendable_type' => 'teacher',
            'attendable_id' => $teacher->id,
            'status' => 'sakit',
            'notes' => 'Ditolak',
        ])->assertForbidden();

        $this->post('/attendances/generate-absent')->assertForbidden();

        $this->post('/users', [
            'name' => 'Akun Ditolak',
            'username' => '196805121995129999',
            'role' => 'piket',
            'password' => 'secret123',
        ])->assertForbidden();
    }

    public function test_admin_can_manage_kepala_madrasah_account_from_settings(): void
    {
        $this->actingAs($this->admin);

        $this->post('/users', [
            'name' => 'Kepala Madrasah Baru',
            'username' => 'kepala-baru',
            'role' => 'kepala_madrasah',
            'password' => 'secret123',
        ])->assertRedirect()->assertSessionHas('success');

        $created = User::query()->where('username', 'kepala-baru')->firstOrFail();
        $this->assertSame('kepala_madrasah', $created->role);
        $this->assertNull($created->teacher_id);

        $this->get('/settings/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SettingsPage')
                ->where('users', function ($users) use ($created): bool {
                    $collection = collect($users);
                    $roleValues = $collection->pluck('role')->unique()->values()->all();

                    return $collection->contains('id', $created->id)
                        && in_array('kepala_madrasah', $roleValues, true)
                        && collect($roleValues)->every(
                            fn ($role): bool => in_array($role, ['admin', 'piket', 'kepala_madrasah'], true)
                        );
                }));

        $this->put("/users/{$created->id}", [
            'name' => 'Kepala Madrasah Diperbarui',
            'username' => 'kepala-baru',
            'role' => 'kepala_madrasah',
            'password' => '',
            'kiosk_pin' => '',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('Kepala Madrasah Diperbarui', $created->fresh()->name);

        // Akun guru tetap dikelola melalui Data Guru, bukan Pengaturan.
        $this->post('/users', [
            'name' => 'Guru Ditolak',
            'username' => 'guru-ditolak',
            'role' => 'guru',
            'password' => 'secret123',
        ])->assertSessionHasErrors('role');
    }
}
