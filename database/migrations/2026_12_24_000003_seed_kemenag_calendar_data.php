<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE = 'Keputusan Dirjen Pendis Kemenag No. 4860 Tahun 2026';

    public function up(): void
    {
        $now = now();

        $events = [
            // Semester Gasal 2026/2027
            ['2026-07-13', '2026-07-13', 'Awal Masuk Tahun Ajaran 2026/2027', 'semester', 'Hari pertama masuk madrasah untuk Tahun Ajaran 2026/2027.'],
            ['2026-07-13', '2026-07-18', 'Pengenalan Lingkungan Madrasah (MPLS)', 'mpls', 'Rentang waktu pengenalan lingkungan madrasah bagi murid baru.'],
            ['2026-11-23', '2026-12-05', 'Asesmen Sumatif Akhir Semester (ASAS) Gasal', 'asesmen', 'Rentang pelaksanaan Asesmen Sumatif Akhir Semester gasal.'],
            ['2026-12-18', '2026-12-19', 'Penyerahan Laporan Hasil Belajar Semester Gasal', 'rapor', 'Pembagian rapor semester gasal, menyesuaikan hari efektif madrasah.'],

            // Semester Genap 2026/2027
            ['2027-01-03', '2027-01-03', 'Hari Amal Bakti (HAB) Kementerian Agama RI', 'kegiatan', 'Peringatan Hari Amal Bakti Kementerian Agama RI.'],
            ['2027-01-04', '2027-01-04', 'Awal Masuk Semester Genap 2026/2027', 'semester', 'Hari pertama kegiatan pembelajaran semester genap Tahun Ajaran 2026/2027.'],
            ['2027-03-29', '2027-05-15', 'Ujian Madrasah (UM)', 'ujian', 'Rentang waktu pelaksanaan Ujian Madrasah.'],
            ['2027-05-24', '2027-06-05', 'Asesmen Sumatif Akhir Semester (ASAS) Genap', 'asesmen', 'Perkiraan rentang waktu pelaksanaan ASAS semester genap.'],
            ['2027-06-18', '2027-06-19', 'Penyerahan Laporan Hasil Belajar Semester Genap', 'rapor', 'Pembagian rapor semester genap, menyesuaikan hari efektif madrasah.'],
        ];

        foreach ($events as [$startDate, $endDate, $title, $category, $description]) {
            $exists = DB::table('calendar_events')
                ->where('title', $title)
                ->where('start_date', $startDate)
                ->where('end_date', $endDate)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('calendar_events')->insert([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'title' => $title,
                'category' => $category,
                'description' => $description,
                'source' => self::SOURCE,
                'academic_year' => '2026/2027',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Hari libur nasional & cuti bersama 2026 (SKB 3 Menteri).
        $nationalHolidays = [
            ['2026-01-01', '2026-01-01', 'Tahun Baru Masehi 2026', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-01-16', '2026-01-16', 'Isra Mikraj Nabi Muhammad SAW', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-02-16', '2026-02-16', 'Cuti Bersama Tahun Baru Imlek 2577', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-02-17', '2026-02-17', 'Tahun Baru Imlek 2577', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-03-18', '2026-03-18', 'Cuti Bersama Hari Suci Nyepi', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-03-19', '2026-03-19', 'Hari Suci Nyepi', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-03-20', '2026-03-20', 'Cuti Bersama Idulfitri 1447 H', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-03-21', '2026-03-22', 'Idulfitri 1447 H', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-03-23', '2026-03-23', 'Cuti Bersama Idulfitri 1447 H', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-03-24', '2026-03-24', 'Cuti Bersama Idulfitri 1447 H', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-04-03', '2026-04-03', 'Wafat Yesus Kristus', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-04-05', '2026-04-05', 'Hari Paskah', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-05-01', '2026-05-01', 'Hari Buruh Internasional', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-05-14', '2026-05-14', 'Kenaikan Yesus Kristus', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-05-15', '2026-05-15', 'Cuti Bersama Kenaikan Yesus Kristus', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-05-27', '2026-05-27', 'Idul Adha 1447 H', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-05-28', '2026-05-28', 'Cuti Bersama Idul Adha 1447 H', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-05-31', '2026-05-31', 'Hari Raya Waisak 2570 BE', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-06-01', '2026-06-01', 'Hari Lahir Pancasila', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-06-16', '2026-06-16', 'Tahun Baru Islam 1448 H', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-08-17', '2026-08-17', 'Hari Kemerdekaan RI', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-08-25', '2026-08-25', 'Maulid Nabi Muhammad SAW', 'Hari libur nasional 2026 (SKB 3 Menteri).'],
            ['2026-12-24', '2026-12-24', 'Cuti Bersama Hari Raya Natal', 'Cuti bersama 2026 (SKB 3 Menteri).'],
            ['2026-12-25', '2026-12-25', 'Hari Raya Natal', 'Hari libur nasional 2026 (SKB 3 Menteri).'],

            // Hari libur nasional & cuti bersama 2027 (SKB 3 Menteri).
            ['2027-01-01', '2027-01-01', 'Tahun Baru Masehi 2027', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-01-05', '2027-01-05', 'Isra Mikraj Nabi Muhammad SAW', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-02-05', '2027-02-05', 'Cuti Bersama Tahun Baru Imlek 2578', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-02-06', '2027-02-06', 'Tahun Baru Imlek 2578', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-03-08', '2027-03-08', 'Hari Suci Nyepi', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-03-09', '2027-03-09', 'Cuti Bersama Idulfitri 1448 H', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-03-10', '2027-03-11', 'Idulfitri 1448 H', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-03-12', '2027-03-12', 'Cuti Bersama Idulfitri 1448 H', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-03-15', '2027-03-15', 'Cuti Bersama Idulfitri 1448 H', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-03-25', '2027-03-25', 'Cuti Bersama Wafat Yesus Kristus', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-03-26', '2027-03-26', 'Wafat Yesus Kristus', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-03-28', '2027-03-28', 'Hari Paskah', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-05-01', '2027-05-01', 'Hari Buruh Internasional', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-05-06', '2027-05-06', 'Kenaikan Yesus Kristus', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-05-17', '2027-05-17', 'Idul Adha 1448 H', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-05-18', '2027-05-18', 'Cuti Bersama Idul Adha 1448 H', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-05-19', '2027-05-19', 'Cuti Bersama Hari Raya Waisak', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-05-20', '2027-05-20', 'Hari Raya Waisak 2571 BE', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-06-01', '2027-06-01', 'Hari Lahir Pancasila', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-06-06', '2027-06-06', 'Tahun Baru Islam 1449 H', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-08-15', '2027-08-15', 'Maulid Nabi Muhammad SAW', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-08-17', '2027-08-17', 'Hari Kemerdekaan RI', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-12-24', '2027-12-24', 'Cuti Bersama Hari Raya Natal', 'Cuti bersama 2027 (SKB 3 Menteri).'],
            ['2027-12-25', '2027-12-25', 'Hari Raya Natal', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
            ['2027-12-26', '2027-12-26', 'Isra Mikraj Nabi Muhammad SAW', 'Hari libur nasional 2027 (SKB 3 Menteri).'],
        ];

        foreach ($nationalHolidays as [$date, $endDate, $name, $description]) {
            $exists = DB::table('holidays')
                ->where('date', $date)
                ->exists()
                || DB::table('holidays')
                    ->where('is_national', true)
                    ->where('date', '<=', $endDate)
                    ->where(function ($query) use ($endDate): void {
                        $query->where('end_date', '>=', $endDate)
                            ->orWhereNull('end_date');
                    })
                    ->exists();

            if ($exists) {
                continue;
            }

            DB::table('holidays')->insert([
                'date' => $date,
                'end_date' => $endDate,
                'name' => $name,
                'description' => $description,
                'is_national' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Hari libur madrasah sesuai Kaldik Kemenag TA 2026/2027.
        $schoolHolidays = [
            ['2026-12-21', '2027-01-02', 'Libur Semester Gasal', 'Libur semester gasal Tahun Ajaran 2026/2027 (Kaldik Kemenag TA 2026/2027).'],
            ['2027-03-06', '2027-03-13', 'Libur Sekitar Idulfitri 1448 H', 'Libur sekitar Hari Raya Idulfitri 1448 H, menyesuaikan ketetapan pemerintah (Kaldik Kemenag TA 2026/2027).'],
            ['2027-06-21', '2027-07-10', 'Libur Akhir Tahun Ajaran 2026/2027', 'Libur akhir Tahun Ajaran 2026/2027 (Kaldik Kemenag TA 2026/2027).'],
        ];

        foreach ($schoolHolidays as [$date, $endDate, $name, $description]) {
            $exists = DB::table('holidays')
                ->where('date', $date)
                ->exists()
                || DB::table('holidays')
                    ->where('name', $name)
                    ->exists();

            if ($exists) {
                continue;
            }

            DB::table('holidays')->insert([
                'date' => $date,
                'end_date' => $endDate,
                'name' => $name,
                'description' => $description,
                'is_national' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('calendar_events')
            ->where('source', self::SOURCE)
            ->delete();

        DB::table('holidays')
            ->where(function ($query): void {
                $query->where('description', 'like', '%SKB 3 Menteri%')
                    ->orWhere('description', 'like', '%Kaldik Kemenag TA 2026/2027%');
            })
            ->delete();
    }
};
