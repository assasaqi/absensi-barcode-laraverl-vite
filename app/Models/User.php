<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'password',
        'role',
        'teacher_id',
        'kiosk_pin_hash',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'kiosk_pin_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * Guru yang memiliki tugas tambahan Waka Kurikulum mendapat akses
     * mengelola jadwal mengajar, jadwal piket, dan jabatan/tugas tambahan guru.
     */
    public function isWakaKurikulum(): bool
    {
        if (! $this->teacher_id) {
            return false;
        }

        return (bool) Cache::rememberForever(
            Teacher::wakaCacheKey((int) $this->teacher_id),
            function (): bool {
                $teacher = $this->relationLoaded('teacher')
                    ? $this->teacher
                    : Teacher::query()->select(['id', 'additional_tasks'])->find($this->teacher_id);
                $target = mb_strtolower(Teacher::ADDITIONAL_TASK_WAKA_KURIKULUM);

                foreach ($teacher?->additionalTaskLabels() ?? [] as $task) {
                    if (mb_strtolower($task) === $target) {
                        return true;
                    }
                }

                return false;
            },
        );
    }

    /**
     * Return class IDs taught as homeroom teacher in the currently active academic year.
     *
     * @return list<int>
     */
    /** @var list<int>|null */
    private ?array $homeroomClassIdsCache = null;

    public function activeHomeroomClassIds(): array
    {
        if (! $this->teacher_id) {
            return [];
        }

        if ($this->homeroomClassIdsCache !== null) {
            return $this->homeroomClassIdsCache;
        }

        $version = (int) Cache::rememberForever('school_structure.version', fn () => 1);

        return $this->homeroomClassIdsCache = Cache::rememberForever(
            "user:{$this->teacher_id}:homeroom_class_ids:v{$version}",
            fn () => SchoolClass::query()
                ->where('homeroom_teacher_id', $this->teacher_id)
                ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
        );
    }
}
