<?php

namespace App\Console\Commands;

use App\Services\GenerateAlpaService;
use Illuminate\Console\Command;

class GenerateAbsentCommand extends Command
{
    protected $signature = 'attendance:generate-absent {--date= : Tanggal target YYYY-MM-DD}';

    protected $description = 'Tandai siswa aktif (dan guru yang punya jadwal mengajar hari itu) tanpa presensi sebagai Alpa.';

    public function handle(GenerateAlpaService $service): int
    {
        $result = $service->generateForDate($this->option('date'));

        if ($result['skipped']) {
            $this->info("[{$result['date']}] {$result['reason']}");

            return self::SUCCESS;
        }

        $this->info("[{$result['date']}] Berhasil membuat {$result['createdCount']} catatan Alpa.");

        return self::SUCCESS;
    }
}
