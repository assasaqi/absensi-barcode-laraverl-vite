<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Teacher extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'nip',
        'nuptk',
        'name',
        'position',
        'phone',
        'photo_path',
        'qr_token',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Teacher $teacher): void {
            if (empty($teacher->qr_token)) {
                $teacher->qr_token = 'TCH-'.Str::uuid()->toString();
            }
        });

        static::deleted(fn () => SchoolClass::bumpHomeroomCacheVersion());
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function homeroomClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'homeroom_teacher_id');
    }

    public function attendances(): MorphMany
    {
        return $this->morphMany(Attendance::class, 'attendable');
    }

    /**
     * Label jabatan untuk tampilan. Guru aktif tidak menampilkan akhiran "(Nonaktif)".
     */
    public function positionLabel(): string
    {
        $position = trim((string) $this->position);

        if ($this->is_active) {
            $position = self::stripInactiveSuffix($position) ?? '';
        }

        return $position !== '' ? $position : 'Guru';
    }

    public static function stripInactiveSuffix(?string $position): ?string
    {
        if ($position === null) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/\s*\(\s*nonaktif\s*\)\s*$/iu', '', $position));

        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Jabatan guru masih umum (kosong / "Guru" / "Guru Mata Pelajaran"),
     * sehingga aman diisi otomatis dari mata pelajaran jadwal.
     */
    public static function isGenericPosition(?string $position): bool
    {
        $base = trim((string) preg_replace('/\s*\(\s*nonaktif\s*\)\s*$/iu', '', trim((string) $position)));

        return $base === '' || in_array(mb_strtolower($base), ['guru', 'guru mata pelajaran'], true);
    }

    /**
     * Isi jabatan guru yang masih umum menjadi "Guru <mapel>".
     * Jabatan struktural/khusus tidak ditimpa.
     */
    public function syncPositionFromMapel(string $mapel): bool
    {
        $raw = trim((string) $this->position);

        if (! self::isGenericPosition($raw)) {
            return false;
        }

        $mapel = trim($mapel);
        if ($mapel === '') {
            return false;
        }

        $hasInactiveSuffix = (bool) preg_match('/\s*\(\s*nonaktif\s*\)\s*$/iu', $raw);
        $this->position = 'Guru '.$mapel.($hasInactiveSuffix ? ' (Nonaktif)' : '');
        $this->save();

        return true;
    }
}
