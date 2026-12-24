<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\AttendanceRule;
use App\Models\SchoolSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ProductionSeeder extends Seeder
{
    /**
     * Seed minimal clean data for initial production deployment (idempotent, zero dummy data).
     */
    public function run(): void
    {
        $timezone = env('INIT_SCHOOL_TIMEZONE', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);

        if (! SchoolSetting::query()->exists()) {
            SchoolSetting::create([
                'name' => env('INIT_SCHOOL_NAME', 'Nama Madrasah Anda'),
                'npsn' => env('INIT_SCHOOL_NPSN', ''),
                'address' => env('INIT_SCHOOL_ADDRESS', ''),
                'principal_name' => env('INIT_PRINCIPAL_NAME', ''),
                'principal_nip' => env('INIT_PRINCIPAL_NIP') ?: null,
                'timezone' => $timezone,
                'operational_days' => [1, 2, 3, 4, 5],
                'scan_cooldown_minutes' => 5,
            ]);
        }

        if (! AcademicYear::query()->exists()) {
            $isSecondHalf = $now->month >= 7;
            $startYear = $isSecondHalf ? $now->year : $now->year - 1;
            $endYear = $startYear + 1;

            AcademicYear::create([
                'name' => "{$startYear}/{$endYear}",
                'semester' => $isSecondHalf ? 'ganjil' : 'genap',
                'start_date' => $isSecondHalf ? "{$startYear}-07-01" : "{$endYear}-01-01",
                'end_date' => $isSecondHalf ? "{$startYear}-12-31" : "{$endYear}-06-30",
                'is_active' => true,
            ]);
        }

        if (! AttendanceRule::query()->exists()) {
            $defaultRules = [
                [
                    'target_type' => 'student',
                    'day_of_week' => null,
                    'check_in_time' => '07:00',
                    'late_tolerance_minutes' => 15,
                    'check_in_cutoff_time' => '10:30',
                    'check_out_start_time' => '13:30',
                ],
                [
                    'target_type' => 'student',
                    'day_of_week' => 5,
                    'check_in_time' => '07:00',
                    'late_tolerance_minutes' => 15,
                    'check_in_cutoff_time' => '09:30',
                    'check_out_start_time' => '11:30',
                ],
                [
                    'target_type' => 'teacher',
                    'day_of_week' => null,
                    'check_in_time' => '06:45',
                    'late_tolerance_minutes' => 15,
                    'check_in_cutoff_time' => '11:00',
                    'check_out_start_time' => '14:00',
                ],
                [
                    'target_type' => 'teacher',
                    'day_of_week' => 5,
                    'check_in_time' => '06:45',
                    'late_tolerance_minutes' => 15,
                    'check_in_cutoff_time' => '10:00',
                    'check_out_start_time' => '12:00',
                ],
            ];

            foreach ($defaultRules as $rule) {
                AttendanceRule::create($rule);
            }
        }

        if (! User::query()->where('role', 'admin')->exists()) {
            $adminUsername = env('INIT_ADMIN_USERNAME', '50202062186002');
            $adminPassword = env('INIT_ADMIN_PASSWORD', 'GantiPasswordSegera!123');
            $adminPin = env('INIT_ADMIN_KIOSK_PIN', '482910');

            User::create([
                'name' => env('INIT_ADMIN_NAME', 'Administrator Madrasah'),
                'username' => $adminUsername,
                'password' => Hash::make($adminPassword),
                'role' => 'admin',
                'teacher_id' => null,
                'kiosk_pin_hash' => $adminPin ? Hash::make((string) $adminPin) : null,
                'is_active' => true,
            ]);

            if ($this->command) {
                $this->command->info("Akun Super Admin awal dibuat: {$adminUsername}");
                if ($adminPassword === 'GantiPasswordSegera!123') {
                    $this->command->warn('PERINGATAN: Anda menggunakan password & PIN bawaan. Segera ubah melalui menu Pengaturan -> Akun & PIN Kiosk!');
                }
            }
        }
    }
}
