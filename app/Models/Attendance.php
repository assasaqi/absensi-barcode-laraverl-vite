<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Attendance extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'date',
        'attendable_type',
        'attendable_id',
        'check_in',
        'check_out',
        'last_scanned_at',
        'status',
        'notes',
        'recorded_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'last_scanned_at' => 'datetime',
        ];
    }

    public function attendable(): MorphTo
    {
        return $this->morphTo();
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class);
    }

    protected static function booted(): void
    {
        static::saved(function (Attendance $attendance): void {
            if ($attendance->date) {
                self::bumpDailyVersion($attendance->date->format('Y-m-d'));
            }
        });

        static::deleted(function (Attendance $attendance): void {
            if ($attendance->date) {
                self::bumpDailyVersion($attendance->date->format('Y-m-d'));
            }
        });
    }

    public static function dailyVersion(string $date): string
    {
        return (string) Cache::rememberForever(
            "attendance.daily_version:{$date}",
            static fn (): string => Str::random(12),
        );
    }

    public static function bumpDailyVersion(string $date): void
    {
        Cache::forever("attendance.daily_version:{$date}", Str::random(12));
    }
}
