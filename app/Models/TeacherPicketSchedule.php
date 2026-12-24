<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherPicketSchedule extends Model
{
    /**
     * @var list<string>
     */
    public const KEGIATAN_OPTIONS = [
        'Piket gerbang madrasah',
        'Piket kantor',
        'Piket kelas',
        'Piket halaman madrasah',
        'Piket kebersihan madrasah',
        'Piket kehadiran siswa',
        'Piket perpustakaan',
        'Piket UKS',
        'Piket ibadah',
        'Piket kegiatan madrasah',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'teacher_id',
        'day_of_week',
        'jam_masuk',
        'jam_pulang',
        'kegiatan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'teacher_id' => 'integer',
            'day_of_week' => 'integer',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
