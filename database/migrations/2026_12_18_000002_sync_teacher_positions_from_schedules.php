<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sinkronkan jabatan guru yang masih umum ("Guru" / "Guru Mata Pelajaran" / kosong)
     * dari mata pelajaran jadwal mengajar yang sudah tersimpan.
     * Jabatan struktural atau khusus tidak diubah.
     */
    public function up(): void
    {
        $genericPositions = ['', 'guru', 'guru mata pelajaran'];

        $teachers = DB::table('teachers')
            ->select(['id', 'position'])
            ->orderBy('id')
            ->get();

        foreach ($teachers as $teacher) {
            $raw = trim((string) $teacher->position);
            $hasInactiveSuffix = (bool) preg_match('/\s*\(\s*nonaktif\s*\)\s*$/iu', $raw);
            $base = trim((string) preg_replace('/\s*\(\s*nonaktif\s*\)\s*$/iu', '', $raw));

            if (! in_array(mb_strtolower($base), $genericPositions, true)) {
                continue;
            }

            $mapel = trim((string) DB::table('teaching_schedules')
                ->where('teacher_id', $teacher->id)
                ->orderBy('day_of_week')
                ->orderBy('id')
                ->value('mapel'));

            if ($mapel === '') {
                continue;
            }

            DB::table('teachers')
                ->where('id', $teacher->id)
                ->update([
                    'position' => 'Guru '.$mapel.($hasInactiveSuffix ? ' (Nonaktif)' : ''),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Perubahan data jabatan tidak dikembalikan otomatis.
    }
};
