<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class OptimizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_school_setting_and_academic_year_cache_are_invalidated_on_update(): void
    {
        $setting = SchoolSetting::current();
        $this->assertSame($setting->name, SchoolSetting::current()->name);

        $setting->update(['name' => 'Nama Madrasah Hasil Optimasi']);
        $this->assertSame('Nama Madrasah Hasil Optimasi', SchoolSetting::current()->name);

        $currentYear = AcademicYear::current();
        $this->assertNotNull($currentYear);

        $nextYear = AcademicYear::create([
            'name' => '2027/2028',
            'semester' => 'ganjil',
            'start_date' => '2027-07-01',
            'end_date' => '2028-06-30',
            'is_active' => false,
        ]);

        $this->assertSame($currentYear->id, AcademicYear::current()->id);

        AcademicYear::query()->update(['is_active' => false]);
        $nextYear->update(['is_active' => true]);

        $this->assertSame($nextYear->id, AcademicYear::current()->id);
    }

    public function test_cached_models_are_rehydrated_with_serializing_cache_store(): void
    {
        $cachePath = storage_path('framework/testing-cache-'.Str::lower(Str::random(8)));
        config([
            'cache.default' => 'file',
            'cache.stores.file.path' => $cachePath,
        ]);

        try {
            Cache::flush();
            SchoolSetting::forgetCurrentCache();
            AcademicYear::forgetCurrentCache();

            $setting = SchoolSetting::current();
            $year = AcademicYear::current();

            $cachedSetting = SchoolSetting::currentOrNull();
            $this->assertInstanceOf(SchoolSetting::class, $cachedSetting);
            $this->assertTrue($cachedSetting->exists);
            $this->assertSame($setting->name, $cachedSetting->name);
            $this->assertSame($setting->operational_days, $cachedSetting->operational_days);

            $cachedYear = AcademicYear::current();
            $this->assertInstanceOf(AcademicYear::class, $cachedYear);
            $this->assertTrue($cachedYear->exists);
            $this->assertSame($year?->id, $cachedYear?->id);
            $this->assertSame($year?->start_date?->format('Y-m-d'), $cachedYear?->start_date?->format('Y-m-d'));

            $cachedSetting->update(['name' => 'Nama dari Cache File']);
            $this->assertSame('Nama dari Cache File', SchoolSetting::current()->name);
        } finally {
            Cache::flush();
            File::deleteDirectory($cachePath);
        }
    }

    public function test_today_attendance_endpoint_returns_etag_and_304_when_unchanged(): void
    {
        $this->actingAs(User::query()->where('role', 'piket')->firstOrFail());

        $first = $this->getJson('/api/attendance/today');
        $first->assertOk();

        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $second = $this->withHeader('If-None-Match', (string) $etag)
            ->getJson('/api/attendance/today');
        $second->assertStatus(304);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(
            0,
            collect($queries)->filter(fn ($q) => str_contains(strtolower($q['query']), 'attendances'))->count(),
            '304 Not Modified must not query attendances table'
        );

        // Saat presensi baru disimpan untuk hari ini, ETag harus langsung berubah
        $setting = SchoolSetting::current();
        $today = CarbonImmutable::now($setting->timezone ?: 'Asia/Jakarta')->toDateString();
        $student = Student::query()->where('is_active', true)->firstOrFail();
        Attendance::query()->updateOrCreate(
            [
                'date' => $today,
                'attendable_type' => 'student',
                'attendable_id' => $student->id,
            ],
            [
                'status' => 'hadir',
                'check_in' => '07:00:00',
            ]
        );

        $third = $this->withHeader('If-None-Match', (string) $etag)
            ->getJson('/api/attendance/today');
        $third->assertOk();
        $this->assertNotSame($etag, $third->headers->get('ETag'));
    }

    public function test_master_data_settings_and_dashboard_avoid_overfetching(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/teachers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('students', [])
                ->where('classes', [])
                ->where('academicYears', [])
            );

        $this->get('/students')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('teachers', [])
                ->where('academicYears', [])
            );

        $this->get('/settings/school')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('academicYears', [])
                ->where('rules', [])
                ->where('holidays', [])
                ->where('users', [])
            );

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('totalTeachers', Teacher::query()->where('is_active', true)->count())
                ->where('totalStudents', Student::query()->where('is_active', true)->count())
                ->missing('rules')
            );
    }
}
