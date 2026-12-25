<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CalendarAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kepala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->kepala = User::query()->where('role', 'kepala_madrasah')->firstOrFail();
    }

    public function test_admin_can_view_calendar_with_holidays_events_and_academic_years(): void
    {
        $expectedToday = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $this->actingAs($this->admin)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarPage')
                ->where('today', $expectedToday)
                ->has('holidays', Holiday::query()->count())
                ->where('holidays.0.name', 'Tahun Baru Masehi 2026')
                ->where('holidays.0.isNational', true)
                ->has('events', CalendarEvent::query()->count())
                ->where('events.0.title', 'Awal Masuk Tahun Ajaran 2026/2027')
                ->where('events.0.category', 'semester')
                ->where('events.2.title', 'Asesmen Sumatif Akhir Semester (ASAS) Gasal')
                ->where('events.2.category', 'asesmen')
                ->where('events.6.title', 'Ujian Madrasah (UM)')
                ->where('events.6.category', 'ujian')
                ->has('academicYears', 1)
                ->where('academicYears.0.isActive', true)
                ->where('auth.user.role', 'admin'));
    }

    public function test_kepala_madrasah_can_view_calendar_read_only(): void
    {
        $this->actingAs($this->kepala)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarPage')
                ->where('auth.user.role', 'kepala_madrasah')
                ->has('holidays')
                ->has('events')
                ->has('academicYears'));
    }

    public function test_teachers_and_wali_kelas_can_view_calendar_read_only(): void
    {
        foreach (['guru', 'wali_kelas'] as $role) {
            $user = User::query()->where('role', $role)->firstOrFail();

            $this->actingAs($user)
                ->get('/calendar')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('CalendarPage')
                    ->where('auth.user.role', $role)
                    ->where('auth.user.isWakaKurikulum', false)
                    ->has('holidays')
                    ->has('events')
                    ->has('academicYears'));

            $this->actingAs($user)->get('/holidays')->assertForbidden();
            $this->actingAs($user)->post('/holidays', [
                'date' => '2027-02-10',
                'end_date' => '2027-02-10',
                'name' => 'Ditolak Guru Biasa',
            ])->assertForbidden();
            $this->actingAs($user)->post('/calendar-events', [
                'start_date' => '2027-02-12',
                'end_date' => '2027-02-12',
                'title' => 'Ditolak Guru Biasa',
                'category' => 'kegiatan',
            ])->assertForbidden();
        }
    }

    public function test_calendar_is_restricted_for_non_teacher_piket_and_guest(): void
    {
        $piket = User::query()->where('role', 'piket')->firstOrFail();
        $this->actingAs($piket)->get('/calendar')->assertForbidden();
        $this->actingAs($piket)->get('/holidays')->assertForbidden();

        auth()->logout();
        $this->get('/calendar')->assertRedirect('/login');
    }

    public function test_waka_kurikulum_can_view_and_manage_holidays_and_calendar_events(): void
    {
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $guru->teacher->update(['additional_tasks' => ['Waka Kurikulum']]);
        $waka = $guru->fresh();

        $this->actingAs($waka)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarPage')
                ->where('auth.user.role', 'guru')
                ->where('auth.user.isWakaKurikulum', true));

        $this->actingAs($waka)
            ->get('/holidays')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarPage')
                ->where('initialAgendaOpen', true));

        // Create, edit, delete Holiday as Waka Kurikulum
        $this->actingAs($waka)
            ->post('/holidays', [
                'date' => '2027-05-10',
                'end_date' => '2027-05-11',
                'name' => 'Libur Waka Kurikulum',
                'description' => 'Ditetapkan Waka',
                'is_national' => false,
            ])
            ->assertRedirect();

        $holiday = Holiday::query()->where('name', 'Libur Waka Kurikulum')->firstOrFail();

        $this->actingAs($waka)
            ->put("/holidays/{$holiday->id}", [
                'date' => '2027-05-10',
                'end_date' => '2027-05-12',
                'name' => 'Libur Waka Kurikulum Update',
                'description' => 'Diubah Waka',
                'is_national' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('holidays', [
            'id' => $holiday->id,
            'name' => 'Libur Waka Kurikulum Update',
            'is_national' => 1,
        ]);

        $this->actingAs($waka)->delete("/holidays/{$holiday->id}")->assertRedirect();
        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);

        // Create, edit, delete CalendarEvent as Waka Kurikulum
        $this->actingAs($waka)
            ->post('/calendar-events', [
                'start_date' => '2027-06-15',
                'end_date' => '2027-06-17',
                'title' => 'Rapat Kurikulum',
                'category' => 'kegiatan',
                'description' => 'Agenda kurikulum',
            ])
            ->assertRedirect();

        $event = CalendarEvent::query()->where('title', 'Rapat Kurikulum')->firstOrFail();
        $this->assertSame('Waka Kurikulum', $event->source);

        $this->actingAs($waka)
            ->put("/calendar-events/{$event->id}", [
                'start_date' => '2027-06-15',
                'end_date' => '2027-06-18',
                'title' => 'Rapat Pleno Kurikulum',
                'category' => 'rapor',
                'description' => 'Agenda diperbarui Waka',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'title' => 'Rapat Pleno Kurikulum',
            'category' => 'rapor',
        ]);

        $this->actingAs($waka)->delete("/calendar-events/{$event->id}")->assertRedirect();
        $this->assertDatabaseMissing('calendar_events', ['id' => $event->id]);

        // Linked wali_kelas with Waka Kurikulum task also has edit access
        $wali = User::query()->where('role', 'wali_kelas')->firstOrFail();
        $wali->teacher->update(['additional_tasks' => ['Waka Kurikulum']]);
        $this->actingAs($wali->fresh())
            ->post('/calendar-events', [
                'start_date' => '2027-07-01',
                'end_date' => '2027-07-01',
                'title' => 'Rapat Wali Kurikulum',
                'category' => 'kegiatan',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('calendar_events', ['title' => 'Rapat Wali Kurikulum']);
    }

    public function test_holidays_route_opens_calendar_agenda_for_admin(): void
    {
        $this->actingAs($this->admin)
            ->get('/holidays')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarPage')
                ->where('initialAgendaOpen', true)
                ->has('holidays', Holiday::query()->count())
                ->has('events', CalendarEvent::query()->count()));

        $this->actingAs($this->kepala)
            ->get('/holidays')
            ->assertForbidden();
    }

    public function test_admin_can_create_edit_and_delete_holiday_and_calendar_event(): void
    {
        $this->actingAs($this->admin);

        // Create & update Holiday (same-record edit should succeed without self-overlap error)
        $this->post('/holidays', [
            'date' => '2027-02-01',
            'end_date' => '2027-02-02',
            'name' => 'Libur Awal Uji',
            'description' => 'Keterangan awal',
            'is_national' => false,
        ])->assertRedirect();

        $holiday = Holiday::query()->where('name', 'Libur Awal Uji')->firstOrFail();

        $this->put("/holidays/{$holiday->id}", [
            'date' => '2027-02-01',
            'end_date' => '2027-02-03',
            'name' => 'Libur Uji Diperbarui',
            'description' => 'Diubah admin',
            'is_national' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('holidays', [
            'id' => $holiday->id,
            'name' => 'Libur Uji Diperbarui',
            'is_national' => 1,
        ]);

        // Create, update & delete CalendarEvent
        $this->post('/calendar-events', [
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-12',
            'title' => 'Pesantren Kilat',
            'category' => 'kegiatan',
            'description' => 'Agenda Ramadan',
        ])->assertRedirect();

        $event = CalendarEvent::query()->where('title', 'Pesantren Kilat')->firstOrFail();

        $this->put("/calendar-events/{$event->id}", [
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-14',
            'title' => 'Pesantren Kilat & Bakti Sosial',
            'category' => 'rapor',
            'description' => 'Agenda diperbarui',
        ])->assertRedirect();

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'title' => 'Pesantren Kilat & Bakti Sosial',
            'category' => 'rapor',
        ]);

        $this->delete("/calendar-events/{$event->id}")->assertRedirect();
        $this->assertDatabaseMissing('calendar_events', ['id' => $event->id]);

        // Non-admin cannot mutate calendar events or holidays
        $this->actingAs($this->kepala);
        $this->post('/calendar-events', [
            'start_date' => '2027-04-01',
            'end_date' => '2027-04-01',
            'title' => 'Tidak Boleh',
            'category' => 'kegiatan',
        ])->assertForbidden();
        $this->put("/holidays/{$holiday->id}", [
            'date' => '2027-02-01',
            'end_date' => '2027-02-03',
            'name' => 'Tidak Boleh',
        ])->assertForbidden();
    }
}
