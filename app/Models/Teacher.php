<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Teacher extends Model
{
    public const MAX_ADDITIONAL_TASKS = 12;

    public const MAX_ADDITIONAL_TASK_LENGTH = 80;

    public const ADDITIONAL_TASK_WAKA_KURIKULUM = 'Waka Kurikulum';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nip',
        'nuptk',
        'name',
        'position',
        'additional_tasks',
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
            'additional_tasks' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Teacher $teacher): void {
            if (empty($teacher->qr_token)) {
                $teacher->qr_token = 'TCH-'.Str::uuid()->toString();
            }
        });

        static::saved(fn (Teacher $teacher) => self::forgetWakaCache($teacher->id));
        static::deleted(function (Teacher $teacher): void {
            self::forgetWakaCache($teacher->id);
            SchoolClass::bumpHomeroomCacheVersion();
        });
    }

    public static function wakaCacheKey(int $teacherId): string
    {
        return "teacher:{$teacherId}:is_waka";
    }

    public static function forgetWakaCache(int $teacherId): void
    {
        Cache::forget(self::wakaCacheKey($teacherId));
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

    public function picketSchedules(): HasMany
    {
        return $this->hasMany(TeacherPicketSchedule::class);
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

    /**
     * Tugas tambahan guru (mis. Waka, Guru Piket) dalam bentuk daftar bersih.
     *
     * @return list<string>
     */
    public function additionalTaskLabels(): array
    {
        return self::normalizeAdditionalTasks($this->additional_tasks ?? []);
    }

    /**
     * Normalisasi tugas tambahan: rapikan spasi, buang duplikat (tanpa membedakan huruf besar/kecil),
     * batasi jumlah dan panjang setiap tugas.
     *
     * @return list<string>
     */
    public static function normalizeAdditionalTasks(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[,\n;]+/u', $raw) ?: [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        $seen = [];

        foreach ($raw as $item) {
            if (! is_string($item) && ! is_numeric($item)) {
                continue;
            }

            $label = trim((string) preg_replace('/\s+/u', ' ', (string) $item));
            if ($label === '') {
                continue;
            }

            $label = mb_substr($label, 0, self::MAX_ADDITIONAL_TASK_LENGTH);
            $key = mb_strtolower($label);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $label;

            if (count($normalized) >= self::MAX_ADDITIONAL_TASKS) {
                break;
            }
        }

        return $normalized;
    }
}
