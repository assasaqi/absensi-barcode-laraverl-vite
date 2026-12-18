<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceRule;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seeder_creates_clean_initial_setup_and_is_idempotent(): void
    {
        $this->seed(ProductionSeeder::class);
        // Running a second time must not duplicate records
        $this->seed(ProductionSeeder::class);

        $this->assertSame(1, SchoolSetting::query()->count());
        $this->assertSame(1, AcademicYear::query()->where('is_active', true)->count());
        $this->assertSame(4, AttendanceRule::query()->count());
        $this->assertSame(1, User::query()->where('role', 'admin')->count());

        // Zero dummy operational records
        $this->assertSame(0, Teacher::query()->count());
        $this->assertSame(0, Student::query()->count());
        $this->assertSame(0, Attendance::query()->count());
    }
}
