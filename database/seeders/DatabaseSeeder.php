<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceRule;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $today = $now->toDateString();

        SchoolSetting::create([
            'name' => 'MTs Negeri 1 Harapan',
            'npsn' => '20261234',
            'address' => 'Jl. Pendidikan No. 45, Kota Harapan, Indonesia',
            'principal_name' => 'Drs. H. Ahmad Fauzi, M.Pd.',
            'principal_nip' => '196805121995121001',
            'timezone' => 'Asia/Jakarta',
            'operational_days' => [1, 2, 3, 4, 5],
            'scan_cooldown_minutes' => 5,
        ]);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'start_date' => '2026-07-13',
            'end_date' => '2026-12-20',
            'is_active' => true,
        ]);

        $teachers = [
            Teacher::create([
                'nip' => '198403152010012014',
                'nuptk' => '7647762663300012',
                'name' => 'Siti Aminah, S.Pd.',
                'position' => 'Guru Matematika / Wali Kelas VII-A',
                'phone' => '081234560001',
                'qr_token' => 'TCH-8b3d1e4a-0001-4c9a-9f11-111111111101',
                'is_active' => true,
            ]),
            Teacher::create([
                'nip' => '198711222014021003',
                'nuptk' => '4454765666110023',
                'name' => 'Budi Santoso, M.Pd.',
                'position' => 'Guru Bahasa Indonesia / Wali Kelas VIII-B',
                'phone' => '081234560002',
                'qr_token' => 'TCH-8b3d1e4a-0002-4c9a-9f11-111111111102',
                'is_active' => true,
            ]),
            Teacher::create([
                'nip' => '199002082018012007',
                'nuptk' => '5540768669200034',
                'name' => 'Dewi Lestari, S.Si.',
                'position' => 'Guru IPA Terpadu',
                'phone' => '081234560003',
                'qr_token' => 'TCH-8b3d1e4a-0003-4c9a-9f11-111111111103',
                'is_active' => true,
            ]),
            Teacher::create([
                'nip' => '197909142008011011',
                'nuptk' => '2246757659100045',
                'name' => 'Hendra Wijaya, S.Ag.',
                'position' => 'Guru Pendidikan Agama Islam',
                'phone' => '081234560004',
                'qr_token' => 'TCH-8b3d1e4a-0004-4c9a-9f11-111111111104',
                'is_active' => true,
            ]),
            Teacher::create([
                'nip' => '199305192020122005',
                'nuptk' => '8851771672230056',
                'name' => 'Rina Kusuma, S.Pd.',
                'position' => 'Guru Bahasa Inggris (Nonaktif)',
                'phone' => '081234560005',
                'qr_token' => 'TCH-8b3d1e4a-0005-4c9a-9f11-111111111105',
                'is_active' => false,
            ]),
        ];

        $admin = User::create([
            'name' => 'Rizky Pratama (Operator TU)',
            'username' => '50202062186002',
            'password' => Hash::make('demo1234'),
            'role' => 'admin',
            'teacher_id' => null,
            'kiosk_pin_hash' => Hash::make('1234'),
            'is_active' => true,
        ]);

        $piket = User::create([
            'name' => 'Petugas Piket Madrasah',
            'username' => 'piket',
            'password' => Hash::make('demo1234'),
            'role' => 'piket',
            'teacher_id' => null,
            'kiosk_pin_hash' => Hash::make('1234'),
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Drs. H. Ahmad Fauzi, M.Pd.',
            'username' => '196805121995121001',
            'password' => Hash::make('demo1234'),
            'role' => 'kepala_madrasah',
            'teacher_id' => null,
            'kiosk_pin_hash' => null,
            'is_active' => true,
        ]);

        $waliKelas = User::create([
            'name' => 'Siti Aminah, S.Pd.',
            'username' => '198403152010012014',
            'password' => Hash::make('demo1234'),
            'role' => 'wali_kelas',
            'teacher_id' => $teachers[0]->id,
            'kiosk_pin_hash' => Hash::make('1234'),
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Dewi Lestari, S.Si.',
            'username' => '199002082018012007',
            'password' => Hash::make('demo1234'),
            'role' => 'guru',
            'teacher_id' => $teachers[2]->id,
            'kiosk_pin_hash' => null,
            'is_active' => true,
        ]);

        $class7A = SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => 'VII-A',
            'level' => 'VII',
            'homeroom_teacher_id' => $teachers[0]->id,
        ]);

        $class8B = SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => 'VIII-B',
            'level' => 'VIII',
            'homeroom_teacher_id' => $teachers[1]->id,
        ]);

        $studentsData = [
            ['nisn' => '0123456701', 'nis' => '26001', 'name' => 'Ahmad Zaky Pratama', 'gender' => 'L', 'class_id' => $class7A->id, 'parent_phone' => '081311110001', 'qr_token' => 'STD-7a1c2b3d-0001-4e11-8a01-222222222201', 'is_active' => true],
            ['nisn' => '0123456702', 'nis' => '26002', 'name' => 'Aulia Rahmawati', 'gender' => 'P', 'class_id' => $class7A->id, 'parent_phone' => '081311110002', 'qr_token' => 'STD-7a1c2b3d-0002-4e11-8a01-222222222202', 'is_active' => true],
            ['nisn' => '0123456703', 'nis' => '26003', 'name' => 'Bagus Dwi Putra', 'gender' => 'L', 'class_id' => $class7A->id, 'parent_phone' => '081311110003', 'qr_token' => 'STD-7a1c2b3d-0003-4e11-8a01-222222222203', 'is_active' => true],
            ['nisn' => '0123456704', 'nis' => '26004', 'name' => 'Citra Dewi Anjani', 'gender' => 'P', 'class_id' => $class7A->id, 'parent_phone' => '081311110004', 'qr_token' => 'STD-7a1c2b3d-0004-4e11-8a01-222222222204', 'is_active' => true],
            ['nisn' => '0123456705', 'nis' => '26005', 'name' => 'Dimas Aditya Saputra', 'gender' => 'L', 'class_id' => $class7A->id, 'parent_phone' => '081311110005', 'qr_token' => 'STD-7a1c2b3d-0005-4e11-8a01-222222222205', 'is_active' => true],
            ['nisn' => '0123456706', 'nis' => '25011', 'name' => 'Farah Nabila Azzahra', 'gender' => 'P', 'class_id' => $class8B->id, 'parent_phone' => '081311110006', 'qr_token' => 'STD-7a1c2b3d-0006-4e11-8a01-222222222206', 'is_active' => true],
            ['nisn' => '0123456707', 'nis' => '25012', 'name' => 'Gilang Ramadhan', 'gender' => 'L', 'class_id' => $class8B->id, 'parent_phone' => '081311110007', 'qr_token' => 'STD-7a1c2b3d-0007-4e11-8a01-222222222207', 'is_active' => true],
            ['nisn' => '0123456708', 'nis' => '25013', 'name' => 'Hana Pertiwi', 'gender' => 'P', 'class_id' => $class8B->id, 'parent_phone' => '081311110008', 'qr_token' => 'STD-7a1c2b3d-0008-4e11-8a01-222222222208', 'is_active' => true],
            ['nisn' => '0123456709', 'nis' => '25014', 'name' => 'Iqbal Maulana (Pindah)', 'gender' => 'L', 'class_id' => $class8B->id, 'parent_phone' => '081311110009', 'qr_token' => 'STD-7a1c2b3d-0009-4e11-8a01-222222222209', 'is_active' => false],
        ];

        $students = [];
        foreach ($studentsData as $studentRow) {
            $students[] = Student::create($studentRow);
        }

        // Attendance Rules (default + khusus Hari Jumat day_of_week = 5)
        AttendanceRule::create([
            'target_type' => 'student',
            'day_of_week' => null,
            'check_in_time' => '07:00',
            'late_tolerance_minutes' => 15,
            'check_in_cutoff_time' => '10:30',
            'check_out_start_time' => '13:30',
        ]);
        AttendanceRule::create([
            'target_type' => 'student',
            'day_of_week' => 5,
            'check_in_time' => '07:00',
            'late_tolerance_minutes' => 15,
            'check_in_cutoff_time' => '09:30',
            'check_out_start_time' => '11:30',
        ]);
        AttendanceRule::create([
            'target_type' => 'teacher',
            'day_of_week' => null,
            'check_in_time' => '06:45',
            'late_tolerance_minutes' => 15,
            'check_in_cutoff_time' => '11:00',
            'check_out_start_time' => '14:00',
        ]);
        AttendanceRule::create([
            'target_type' => 'teacher',
            'day_of_week' => 5,
            'check_in_time' => '06:45',
            'late_tolerance_minutes' => 15,
            'check_in_cutoff_time' => '10:00',
            'check_out_start_time' => '12:00',
        ]);

        // Holidays
        Holiday::create([
            'date' => '2026-08-17',
            'name' => 'Hari Kemerdekaan RI',
            'description' => 'Hari Libur Nasional 17 Agustus',
            'is_national' => true,
        ]);
        Holiday::create([
            'date' => '2026-12-25',
            'name' => 'Hari Raya Natal',
            'description' => 'Hari Libur Nasional',
            'is_national' => true,
        ]);

        // Initial attendances for today so dashboard & reports are immediately alive
        $t1 = Attendance::create([
            'date' => $today,
            'attendable_type' => 'teacher',
            'attendable_id' => $teachers[0]->id,
            'check_in' => '06:38:12',
            'check_out' => null,
            'last_scanned_at' => $now->setTime(6, 38, 12),
            'status' => 'hadir',
            'notes' => null,
            'recorded_by' => $piket->id,
        ]);
        Attendance::create([
            'date' => $today,
            'attendable_type' => 'teacher',
            'attendable_id' => $teachers[1]->id,
            'check_in' => '07:08:40',
            'check_out' => null,
            'last_scanned_at' => $now->setTime(7, 8, 40),
            'status' => 'terlambat',
            'notes' => 'Terlambat 8 menit',
            'recorded_by' => $piket->id,
        ]);
        $t3 = Attendance::create([
            'date' => $today,
            'attendable_type' => 'teacher',
            'attendable_id' => $teachers[2]->id,
            'check_in' => null,
            'check_out' => null,
            'last_scanned_at' => null,
            'status' => 'dinas',
            'notes' => 'Rapat MGMP IPA Kabupaten',
            'recorded_by' => $admin->id,
        ]);

        AttendanceLog::create([
            'attendance_id' => $t3->id,
            'actor_id' => $admin->id,
            'action' => 'manual_create',
            'old_values' => null,
            'new_values' => ['status' => 'dinas', 'notes' => 'Rapat MGMP IPA Kabupaten'],
            'reason' => 'Surat Tugas Dinas Luar',
            'created_at' => $now->setTime(7, 15, 0),
        ]);

        Attendance::create([
            'date' => $today,
            'attendable_type' => 'student',
            'attendable_id' => $students[0]->id,
            'check_in' => '06:51:10',
            'check_out' => null,
            'last_scanned_at' => $now->setTime(6, 51, 10),
            'status' => 'hadir',
            'recorded_by' => $piket->id,
        ]);
        Attendance::create([
            'date' => $today,
            'attendable_type' => 'student',
            'attendable_id' => $students[1]->id,
            'check_in' => '07:22:05',
            'check_out' => null,
            'last_scanned_at' => $now->setTime(7, 22, 5),
            'status' => 'terlambat',
            'recorded_by' => $piket->id,
        ]);
        $s3 = Attendance::create([
            'date' => $today,
            'attendable_type' => 'student',
            'attendable_id' => $students[2]->id,
            'check_in' => null,
            'check_out' => null,
            'last_scanned_at' => null,
            'status' => 'sakit',
            'notes' => 'Surat keterangan dokter',
            'recorded_by' => $waliKelas->id,
        ]);

        AttendanceLog::create([
            'attendance_id' => $s3->id,
            'actor_id' => $waliKelas->id,
            'action' => 'manual_create',
            'old_values' => null,
            'new_values' => ['status' => 'sakit', 'notes' => 'Surat keterangan dokter'],
            'reason' => 'Laporan orang tua via WhatsApp',
            'created_at' => $now->setTime(7, 30, 0),
        ]);

        Attendance::create([
            'date' => $today,
            'attendable_type' => 'student',
            'attendable_id' => $students[5]->id,
            'check_in' => '06:48:20',
            'check_out' => null,
            'last_scanned_at' => $now->setTime(6, 48, 20),
            'status' => 'hadir',
            'recorded_by' => $piket->id,
        ]);
    }
}
